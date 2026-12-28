<?php

namespace App\Services;

use App\Models\Database;
use App\Models\Site;
use App\Models\Wordpress;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates a WordPress staging copy and pushes selected parts back to production.
 * Files, database credentials and URL replacement are handled by the daemon.
 */
class WpStagingService
{
    private const DOMAIN_PATTERN = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/';

    private const ALLOWED_PARTS = ['database', 'uploads', 'plugins', 'themes'];

    public function __construct(
        private readonly RemoteDaemonService $daemon,
        private readonly DatabaseCloneService $clone,
        private readonly DatabaseService $databases
    ) {}

    /**
     * @return array{success: bool, message?: string, wordpress?: Wordpress}
     */
    public function create(Site $site, Wordpress $source, string $stagingDomain): array
    {
        if ((string) $source->site_id !== (string) $site->site_id) {
            return $this->error('This WordPress install does not belong to the site.');
        }

        if ($source->staging_of !== null) {
            return $this->error('A staging install cannot be used as a source.');
        }

        if (! $source->database instanceof Database) {
            return $this->error('The source database was not found.');
        }

        $stagingDomain = strtolower(trim($stagingDomain));
        if (strlen($stagingDomain) > 253 || preg_match(self::DOMAIN_PATTERN, $stagingDomain) !== 1) {
            return $this->error('Use a plain domain such as staging.example.com.');
        }

        if ($stagingDomain === strtolower((string) $site->domain)) {
            return $this->error('The staging domain must differ from the site domain.');
        }

        if (Wordpress::where('site_id', $site->site_id)->where('staging_domain', $stagingDomain)->exists()) {
            return $this->error('That staging domain is already in use on this site.');
        }

        $path = dirname((string) $source->path).'/staging-'.str_replace('.', '-', $stagingDomain);
        $homePrefix = '/home/'.$site->username.'/';
        if (! str_starts_with($path, $homePrefix) || $path === (string) $source->path) {
            return $this->error('The staging path is not inside this site.');
        }

        $databaseName = 'wp_stg_'.Str::lower(Str::random(8));
        $cloned = $this->clone->clone($source->database, $databaseName);
        if (! ($cloned['success'] ?? false) || ! $cloned['database'] instanceof Database) {
            return $this->error('Could not clone the source database.');
        }

        /** @var Database $database */
        $database = $cloned['database'];
        $linked = $this->databases->linkDatabaseUser($source->database_user_id, $database->getKey(), $site->site_id);
        if (! ($linked['success'] ?? false)) {
            return $this->error('Could not grant access to the staging database.');
        }

        try {
            if (! $site->server) {
                return ['success' => false, 'message' => 'No server linked.'];
            }
            $result = $this->daemon->send($site->server, 'site.wp-staging-create', [
                'username' => (string) $site->username,
                'source_path' => (string) $source->path,
                'path' => $path,
                'database' => (string) $database->database_name,
                'from' => (string) $site->domain,
                'to' => $stagingDomain,
            ]);
        } catch (Throwable $e) {
            Log::error('WordPress staging failed', ['site_id' => $site->getKey(), 'error' => $e->getMessage()]);

            return $this->error('Could not create the staging copy.');
        }

        if (! ($result['success'] ?? false)) {
            return $this->error('Could not create the staging copy.');
        }

        $staging = new Wordpress;
        $staging->path = $path;
        $staging->username = (string) $source->username;
        $staging->password = (string) $source->password;
        $staging->site_id = (string) $site->site_id;
        $staging->database_id = $database->getKey();
        $staging->database_user_id = $source->database_user_id;
        $staging->staging_domain = $stagingDomain;
        $staging->staging_of = $source->getKey();
        $staging->save();

        return [
            'success' => true,
            'message' => 'Staging copy created for '.$stagingDomain.'.',
            'wordpress' => $staging,
        ];
    }

    /**
     * @param  list<string>  $parts
     * @return array{success: bool, message?: string, output?: string}
     */
    public function push(Site $site, Wordpress $staging, array $parts): array
    {
        if ($staging->staging_of === null || ! $staging->stagingSource instanceof Wordpress) {
            return $this->error('This install is not a staging copy.');
        }

        if ((string) $staging->site_id !== (string) $site->site_id
            || (string) $staging->stagingSource->site_id !== (string) $site->site_id) {
            return $this->error('This staging copy does not belong to the site.');
        }

        $parts = array_values(array_unique(array_map('strtolower', $parts)));
        sort($parts);
        if ($parts === [] || array_diff($parts, self::ALLOWED_PARTS) !== []) {
            return $this->error('Choose one or more of database, uploads, plugins and themes.');
        }

        try {
            if (! $site->server) {
                return ['success' => false, 'message' => 'No server linked.'];
            }
            $result = $this->daemon->send($site->server, 'site.wp-staging-push', [
                'username' => (string) $site->username,
                'path' => (string) $staging->stagingSource->path,
                'staging_path' => (string) $staging->path,
                'parts' => implode(',', $parts),
                'from' => (string) $staging->staging_domain,
                'to' => (string) $site->domain,
            ]);
        } catch (Throwable $e) {
            Log::error('WordPress staging push failed', ['site_id' => $site->getKey(), 'error' => $e->getMessage()]);

            return $this->error('Could not push the staging copy.');
        }

        if (! ($result['success'] ?? false)) {
            return $this->error('Could not push the staging copy.');
        }

        return [
            'success' => true,
            'message' => 'Pushed '.implode(' and ', $parts).' to production.',
            'output' => (string) ($result['output'] ?? ''),
        ];
    }

    /**
     * Remove a staging copy, its cloned database and its files on the server.
     *
     * @return array{success: bool, message?: string, output?: string}
     */
    public function delete(Site $site, Wordpress $staging): array
    {
        if ($staging->staging_of === null || ! $staging->stagingSource instanceof Wordpress) {
            return $this->error('This install is not a staging copy.');
        }

        if ((string) $staging->site_id !== (string) $site->site_id
            || (string) $staging->stagingSource->site_id !== (string) $site->site_id) {
            return $this->error('This staging copy does not belong to the site.');
        }

        $database = $staging->database;
        if (! $database instanceof Database || (string) $database->site_id !== (string) $site->site_id) {
            return $this->error('The staging database was not found.');
        }

        try {
            if (! $site->server) {
                return ['success' => false, 'message' => 'No server linked.'];
            }
            $result = $this->daemon->send($site->server, 'site.wp-staging-delete', [
                'username' => (string) $site->username,
                'path' => (string) $staging->path,
            ]);
        } catch (Throwable $e) {
            Log::error('WordPress staging delete failed', ['site_id' => $site->getKey(), 'error' => $e->getMessage()]);

            return $this->error('Could not delete the staging copy.');
        }

        if (! ($result['success'] ?? false)) {
            return $this->error('Could not delete the staging copy.');
        }

        $removed = $this->databases->deleteDatabase($database->getKey(), $site->site_id);
        if (! ($removed['success'] ?? false)) {
            return $this->error('Staging files were removed, but the database was not deleted.');
        }

        $staging->delete();

        return [
            'success' => true,
            'message' => 'Staging copy deleted.',
            'output' => (string) ($result['output'] ?? ''),
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    private function error(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }
}
