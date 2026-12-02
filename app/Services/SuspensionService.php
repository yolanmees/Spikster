<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Suspends a site or brings it back online.
 *
 * The daemon adds a 503 page to the nginx vhost. The database column only
 * records the requested state so the UI can show it. On failure the old state
 * is kept.
 */
class SuspensionService
{
    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $suspended): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot suspend the panel site');
        }

        $previous = (bool) $site->suspended;

        try {
            $ok = $this->daemon->setSuspended($site->username, $suspended);
        } catch (\Throwable $e) {
            Log::error('SuspensionService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('SuspensionService: daemon rejected suspension change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['suspended' => $suspended]);
        AuditService::logUpdate($site, [
            'suspended' => $previous,
        ], $suspended ? 'Site suspended' : 'Site reactivated');

        return true;
    }
}
