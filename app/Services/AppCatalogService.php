<?php

namespace App\Services;

use App\Models\ModuleReview;
use App\Models\Server;
use App\Models\Site;
use InvalidArgumentException;
use Modules\WordPress\Services\WordPressInstallationService;
use RuntimeException;

/**
 * Reads the curated app catalog and installs one app on a fresh site.
 *
 * The catalog only names known site templates and known installers. A request
 * cannot supply a URL, a script or an installer name, so this stays inside the
 * daemon allowlist.
 */
class AppCatalogService
{
    public const INSTALLERS = ['wordpress', 'none'];

    public function __construct(
        protected SiteTemplateService $templates,
        protected SiteService $sites,
        protected WordPressInstallationService $wordpress
    ) {}

    /**
     * Valid catalog entries as a list, ready for the API and the panel.
     *
     * @return list<array{key: string, name: string, description: string, category: string, site_template: string, installer: string, average_rating: float|null, review_count: int}>
     */
    public function apps(): array
    {
        $result = [];
        $stored = config('app-catalog.apps', []);

        if (! is_array($stored)) {
            return $result;
        }

        foreach ($stored as $key => $app) {
            if (! is_string($key) || ! preg_match('/^[a-z0-9-]+$/', $key) || ! is_array($app)) {
                continue;
            }

            $template = $app['site_template'] ?? null;
            $installer = $app['installer'] ?? null;

            if (! is_string($template) || ! array_key_exists($template, $this->templates->templates())) {
                continue;
            }

            if (! is_string($installer) || ! in_array($installer, self::INSTALLERS, true)) {
                continue;
            }

            $result[] = [
                'key' => $key,
                'name' => is_string($app['name'] ?? null) && $app['name'] !== '' ? $app['name'] : $key,
                'description' => is_string($app['description'] ?? null) ? $app['description'] : '',
                'category' => is_string($app['category'] ?? null) ? $app['category'] : 'App',
                'site_template' => $template,
                'installer' => $installer,
            ];
        }

        // Aggregate review ratings per app key without N+1 queries.
        $ratings = ModuleReview::query()
            ->whereIn('module_name', array_keys($stored))
            ->selectRaw('module_name, AVG(rating) as avg_rating, COUNT(*) as review_count')
            ->groupBy('module_name')
            ->get()
            ->keyBy('module_name');

        foreach ($result as &$entry) {
            $review = $ratings->get($entry['key']);
            $entry['average_rating'] = $review ? round((float) $review->getAttribute('avg_rating'), 2) : null;
            $entry['review_count'] = $review ? (int) $review->getAttribute('review_count') : 0;
        }
        unset($entry);

        return $result;
    }

    /**
     * @return array{key: string, name: string, description: string, category: string, site_template: string, installer: string}
     */
    public function find(string $key): array
    {
        foreach ($this->apps() as $app) {
            if ($app['key'] === $key) {
                return $app;
            }
        }

        throw new InvalidArgumentException("Unknown app: {$key}");
    }

    /**
     * Create a site from a catalog entry and run its known installer.
     *
     * A failed app install removes the fresh site again, so a broken install
     * never leaves a half configured domain behind.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function install(string $key, array $data): array
    {
        $app = $this->find($key);
        $server = $this->server($data['server_id'] ?? null);
        $domain = $this->domain($data['domain'] ?? null);
        $settings = $this->templates->settings($app['site_template']);

        $creation = $settings;
        $creation['server_id'] = $server->id;
        $creation['domain'] = $domain;
        // A fresh app has no build output yet, so serve the web root until
        // the user publishes content there.
        $creation['basepath'] = '/';

        if (isset($data['php']) && is_string($data['php']) && in_array($data['php'], SiteTemplateService::PHP_VERSIONS, true)) {
            $creation['php'] = $data['php'];
        }

        $site = $this->sites->createSite($creation);

        if ($app['installer'] === 'wordpress') {
            $result = $this->wordpress->install([
                'site_id' => $site->site_id,
                'path' => '/',
                'url' => 'https://'.$site->domain,
                'title' => $site->domain,
                'username' => (string) ($data['admin_user'] ?? ''),
                'password' => (string) ($data['admin_password'] ?? ''),
                'admin_email' => (string) ($data['admin_email'] ?? ''),
            ]);

            if (! ($result['success'] ?? false)) {
                try {
                    $this->sites->deleteSite($site);
                } catch (\Throwable $e) {
                    report($e);
                }

                throw new RuntimeException($result['message'] ?? 'App installation failed.');
            }
        }

        AuditService::log('create', $site, 'Installed '.$app['name'].' from app catalog');

        return [
            'success' => true,
            'app' => $app['key'],
            'site_id' => $site->site_id,
            'domain' => $site->domain,
        ];
    }

    protected function server(mixed $serverId): Server
    {
        if (! is_string($serverId) && ! is_int($serverId)) {
            throw new InvalidArgumentException('Select a server.');
        }

        $server = Server::query()
            ->where('id', $serverId)
            ->orWhere('server_id', $serverId)
            ->first();

        if (! $server || (int) $server->status !== 1) {
            throw new InvalidArgumentException('Server not found.');
        }

        return $server;
    }

    protected function domain(mixed $domain): string
    {
        if (! is_string($domain)) {
            throw new InvalidArgumentException('Enter a valid domain.');
        }

        $normal = strtolower(trim($domain));

        if (! preg_match('/^[a-z0-9]+([\-.][a-z0-9]+)*\.[a-z]{2,}$/', $normal)) {
            throw new InvalidArgumentException('Enter a valid domain.');
        }

        if (Site::where('domain', $normal)->exists()) {
            throw new InvalidArgumentException('This domain is already in use.');
        }

        return $normal;
    }
}
