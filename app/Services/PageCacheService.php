<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the full page cache for a hosted site.
 *
 * Only fixed TTL values are accepted. The daemon writes a marked nginx block
 * in both vhosts and restores the old config if nginx rejects the change. The
 * database state is written only after the daemon accepted the change.
 */
class PageCacheService
{
    public const TTL_OPTIONS = [0, 60, 300, 3600, 86400];

    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, int $ttl): bool
    {
        if (! in_array($ttl, self::TTL_OPTIONS, true)) {
            throw new \InvalidArgumentException('Invalid page cache TTL');
        }

        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change page cache for the panel site');
        }

        $previous = (int) $site->page_cache_ttl;

        try {
            $ok = $this->daemon->setPageCache($site->username, $ttl);
        } catch (\Throwable $e) {
            Log::error('PageCacheService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('PageCacheService: daemon rejected page cache change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['page_cache_ttl' => $ttl]);
        AuditService::logUpdate($site, [
            'page_cache_ttl' => $previous,
        ], 'Site page cache '.($ttl === 0 ? 'disabled' : 'set to '.$ttl.' seconds'));

        return true;
    }
}
