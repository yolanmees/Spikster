<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Reloads the PHP FPM service used by one site pool.
 *
 * The daemon checks the pool file before it reloads. The audit line is written
 * only after the daemon accepted the reload.
 */
class PhpFpmReloadService
{
    public function __construct(protected DaemonService $daemon) {}

    public function reload(Site $site): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot reload PHP FPM for the panel site');
        }

        try {
            $ok = $this->daemon->reloadSitePHP($site->username, $site->php);
        } catch (\Throwable $e) {
            Log::error('PhpFpmReloadService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('PhpFpmReloadService: daemon rejected PHP FPM reload', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        AuditService::log('update', $site, 'PHP FPM reloaded for '.$site->domain.' on PHP '.$site->php);

        return true;
    }
}
