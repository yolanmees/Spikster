<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the HTTP to HTTPS redirect for a site.
 *
 * The daemon edits the nginx vhost. The database column only records the
 * requested state so the UI can show it. On failure the old state is kept.
 */
class HttpsRedirectService
{
    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $enabled): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change redirect for the panel site');
        }

        $previous = (bool) $site->https_redirect;

        try {
            $ok = $this->daemon->setHttpsRedirect($site->username, $enabled);
        } catch (\Throwable $e) {
            Log::error('HttpsRedirectService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('HttpsRedirectService: daemon rejected redirect change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['https_redirect' => $enabled]);
        AuditService::logUpdate($site, [
            'https_redirect' => $previous,
        ], 'HTTPS redirect '.($enabled ? 'enabled' : 'disabled'));

        return true;
    }
}
