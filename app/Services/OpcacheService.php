<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls OPcache for a site FPM pool.
 *
 * The daemon writes one switch to the pool file and reloads that PHP version.
 * The database state is written only after the daemon accepted the change.
 */
class OpcacheService
{
    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $enabled): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change OPcache for the panel site');
        }

        $previous = (bool) $site->opcache_enabled;

        try {
            $ok = $this->daemon->setOpcache($site->username, $site->php, $enabled);
        } catch (\Throwable $e) {
            Log::error('OpcacheService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('OpcacheService: daemon rejected OPcache change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['opcache_enabled' => $enabled]);
        AuditService::logUpdate($site, [
            'opcache_enabled' => $previous,
        ], 'OPcache '.($enabled ? 'enabled' : 'disabled'));

        return true;
    }
}
