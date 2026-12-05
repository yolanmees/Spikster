<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Restores a backup on this panel server to a site on another managed server.
 * The archive is copied over SFTP, checked on the target and restored by its daemon.
 */
class RestoreToOtherServerService
{
    public function __construct(
        private BackupTransferService $transfer,
        private RemoteDaemonService $remote,
        private Gate $gate,
    ) {}

    /**
     * @return array<int, array<string, string>> Sites on other servers the user may use
     */
    public function targets(?Authenticatable $user, Site $source): array
    {
        $rows = [];
        $sites = Site::where('server_id', '!=', $source->server_id)
            ->with('server')
            ->orderBy('domain')
            ->get();

        foreach ($sites as $site) {
            if ($site->isPanel() || ! $this->allowed($user, $site)) {
                continue;
            }

            $rows[] = [
                'site_id' => (string) $site->site_id,
                'domain' => (string) $site->domain,
                'server_name' => (string) ($site->server->name ?? ''),
            ];
        }

        return $rows;
    }

    public function restore(
        Backup $backup,
        Site $target,
        bool $restoreFiles,
        bool $restoreDatabase,
        string $password,
        ?Authenticatable $user,
    ): bool {
        if (! $restoreFiles && ! $restoreDatabase) {
            return false;
        }

        $source = $backup->site;
        if (! $source instanceof Site || $source->isPanel() || $target->isPanel()) {
            return false;
        }

        if ($source->site_id === $target->site_id
            || (string) $source->server_id === (string) $target->server_id) {
            return false;
        }

        if (! $this->allowed($user, $source) || ! $this->allowed($user, $target)) {
            return false;
        }

        if (! $backup->isComplete()
            || ($restoreFiles && ! $backup->includes_files)
            || ($restoreDatabase && ! $backup->includes_database)) {
            return false;
        }

        $localPath = (string) ($backup->filepath ?? '');
        if ($localPath === '' || ! is_file($localPath)) {
            return false;
        }

        $checksum = (string) ($backup->checksum ?? '');
        if ($checksum !== '' && ! hash_equals($checksum, (string) hash_file('sha256', $localPath))) {
            return false;
        }

        if ($backup->is_encrypted && $password === '') {
            return false;
        }

        $server = $target->server;
        if (! $server instanceof Server) {
            return false;
        }

        $remotePath = '/tmp/spikster-restore-'.Str::uuid()->toString().'.tar.gz';
        $decryptedPath = '';

        try {
            if (! $this->transfer->upload($server, $localPath, $remotePath)) {
                return false;
            }

            if ($checksum !== '') {
                $checked = $this->remote->send($server, 'backup.checksum', ['filepath' => $remotePath]);
                $output = (string) ($checked['output'] ?? '');
                if (! ($checked['success'] ?? false) || ! hash_equals($checksum, $output)) {
                    return false;
                }
            }

            $archive = $remotePath;
            if ($backup->is_encrypted) {
                $decrypted = $this->remote->send($server, 'backup.decrypt', [
                    'filepath' => $remotePath,
                    'password' => $password,
                ]);
                $archive = (string) ($decrypted['output'] ?? '');
                if (! ($decrypted['success'] ?? false) || ! $this->transfer->isManagedPath($archive)) {
                    return false;
                }

                $decryptedPath = $archive;
            }

            $result = $this->remote->send($server, 'backup.restore', [
                'archive' => $archive,
                'username' => $target->username,
                'db_name' => $target->username,
                'db_root' => (string) $server->database,
                'site_root' => '/home/'.$target->username.'/web',
                'restore_database' => $restoreDatabase ? 'true' : 'false',
                'restore_files' => $restoreFiles ? 'true' : 'false',
            ]);

            if (! ($result['success'] ?? false)) {
                return false;
            }

            Log::info('Cross server restore queued', [
                'backup_id' => $backup->id,
                'source_server_id' => $source->server_id,
                'target_site_id' => $target->site_id,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Cross server restore failed', [
                'backup_id' => $backup->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        } finally {
            if ($decryptedPath !== '') {
                $this->transfer->delete($server, $decryptedPath);
            }

            $this->transfer->delete($server, $remotePath);
        }
    }

    private function allowed(?Authenticatable $user, Site $site): bool
    {
        if ($user instanceof User) {
            return $this->gate->forUser($user)->allows('manageBackups', $site);
        }

        return $this->gate->allows('manageBackups', $site);
    }
}
