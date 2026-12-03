<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Purges the Cloudflare cache for a hosted site.
 *
 * The token and zone lookup stay in CloudflareService. A failed purge never
 * changes site state, and every successful purge is written to the audit log.
 */
class CachePurgeService
{
    public function __construct(protected CloudflareService $cloudflare) {}

    public function purge(Site $site): bool
    {
        if (! $this->cloudflare->isConfigured()) {
            return false;
        }

        try {
            $purged = $this->cloudflare->purgeDomainCache($site->domain);
        } catch (\Throwable $e) {
            Log::error('CachePurgeService: Cloudflare purge failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $purged) {
            return false;
        }

        AuditService::log('cache_purge', $site, 'Cloudflare cache purged for '.$site->domain);

        return true;
    }
}
