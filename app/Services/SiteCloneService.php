<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * SiteCloneService
 *
 * Copies an existing site into a fresh site with a new domain, system user
 * and database. The daemon does the real file and database copy.
 */
class SiteCloneService
{
    public function __construct(
        protected SiteService $siteService,
        protected DaemonService $daemonService
    ) {}

    /**
     * Clone a site into a new site.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \RuntimeException
     */
    public function clone(Site $source, array $data): Site
    {
        if ($source->isPanel()) {
            throw new \RuntimeException('A panel site cannot be cloned.');
        }
        if (! $source->server) {
            throw new \RuntimeException('Source site has no server.');
        }
        if ($this->siteService->domainIsTaken($source->server, $data['domain'])) {
            throw new \RuntimeException('Site domain is already in use on this server.');
        }

        $site = $this->siteService->createSite([
            'server_id' => $source->server_id,
            'domain' => $data['domain'],
            'php' => $data['php'] ?? $source->php,
            'basepath' => $data['basepath'] ?? $source->basepath,
            'nginx' => $source->nginx,
            'php_memory_limit' => $source->php_memory_limit,
            'php_upload_max_filesize' => $source->php_upload_max_filesize,
            'php_max_execution_time' => $source->php_max_execution_time,
            'php_max_input_vars' => $source->php_max_input_vars,
            'php_post_max_size' => $source->php_post_max_size,
            'http2' => $source->http2,
            'http3' => $source->http3,
            'compression_mode' => $source->compression_mode,
            'browser_cache' => $source->browser_cache,
            'proxy_target' => $source->proxy_target,
        ]);

        try {
            $success = $this->daemonService->cloneSite([
                'source_username' => $source->username,
                'source_db_name' => $source->username,
                'source_basepath' => $source->basepath ?? '',
                'id' => $site->site_id,
                'domain' => $site->domain,
                'username' => $site->username,
                'db_name' => $site->username,
                'db_root' => config('spikster.db_root_pass'),
                'php' => $site->php,
                'basepath' => $site->basepath ?? '',
            ]);

            if (! $success) {
                throw new \RuntimeException('Daemon failed to clone site files and database.');
            }
        } catch (\Throwable $e) {
            Log::error('SiteCloneService: clone failed, cleaning up new site', [
                'source_site_id' => $source->site_id,
                'new_site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            try {
                $this->siteService->deleteSite($site);
            } catch (\Throwable $cleanupError) {
                Log::error('SiteCloneService: cleanup failed', [
                    'new_site_id' => $site->site_id,
                    'error' => $cleanupError->getMessage(),
                ]);
            }

            throw new \RuntimeException($e->getMessage(), 0, $e);
        }

        app(WebhookService::class)->dispatch('site.created', [
            'site_id' => $site->site_id,
            'domain' => $site->domain,
            'server_id' => $site->server_id,
            'cloned_from' => $source->site_id,
        ]);

        return $site->fresh() ?? $site;
    }
}
