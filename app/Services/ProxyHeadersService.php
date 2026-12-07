<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the reverse proxy headers for a hosted site.
 *
 * The daemon writes the headers to both the HTTP and TLS vhosts. The database
 * column records the requested state for the UI. On failure the old state is
 * kept.
 */
class ProxyHeadersService
{
    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $enabled): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change proxy headers for the panel site');
        }

        $previous = (bool) $site->proxy_headers;

        try {
            $ok = $this->daemon->setProxyHeaders($site->username, $enabled);
        } catch (\Throwable $e) {
            Log::error('ProxyHeadersService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('ProxyHeadersService: daemon rejected proxy header change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['proxy_headers' => $enabled]);
        AuditService::logUpdate($site, [
            'proxy_headers' => $previous,
        ], 'Site proxy headers '.($enabled ? 'enabled' : 'disabled'));

        return true;
    }
}
