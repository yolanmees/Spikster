<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the HSTS response header for a hosted site.
 *
 * The daemon adds the header to the TLS vhost only. The database column
 * records the requested state for the UI. On failure the old state is kept.
 */
class HstsService
{
    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $enabled): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change HSTS for the panel site');
        }

        $previous = (bool) $site->hsts;

        try {
            $ok = $this->daemon->setHsts($site->username, $enabled);
        } catch (\Throwable $e) {
            Log::error('HstsService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('HstsService: daemon rejected HSTS change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['hsts' => $enabled]);
        AuditService::logUpdate($site, [
            'hsts' => $previous,
        ], 'HSTS '.($enabled ? 'enabled' : 'disabled'));

        return true;
    }
}
