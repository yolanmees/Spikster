<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the maintenance page for a site.
 *
 * The daemon edits the nginx vhost. The database column only records the
 * requested state so the UI can show it. On failure the old state is kept.
 */
class MaintenanceModeService
{
    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $enabled): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change maintenance mode for the panel site');
        }

        $previous = (bool) $site->maintenance_mode;

        try {
            $ok = $this->daemon->setMaintenanceMode($site->username, $enabled);
        } catch (\Throwable $e) {
            Log::error('MaintenanceModeService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('MaintenanceModeService: daemon rejected maintenance change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['maintenance_mode' => $enabled]);
        AuditService::logUpdate($site, [
            'maintenance_mode' => $previous,
        ], 'Maintenance mode '.($enabled ? 'enabled' : 'disabled'));

        return true;
    }
}
