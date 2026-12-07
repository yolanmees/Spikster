<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls whether nginx lists directory contents for a hosted site.
 *
 * The daemon writes the autoindex rule to the site vhost. The database column
 * records the requested state for the UI. On failure the old state is kept.
 */
class DirectoryListingService
{
    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $enabled): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change directory listing for the panel site');
        }

        $previous = (bool) $site->directory_listing;

        try {
            $ok = $this->daemon->setDirectoryListing($site->username, $enabled);
        } catch (\Throwable $e) {
            Log::error('DirectoryListingService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('DirectoryListingService: daemon rejected change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['directory_listing' => $enabled]);
        AuditService::logUpdate($site, [
            'directory_listing' => $previous,
        ], 'Directory listing '.($enabled ? 'enabled' : 'disabled'));

        return true;
    }
}
