<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the HTTP/2 flag on the TLS vhost of a hosted site.
 *
 * New certificates get HTTP/2 from the daemon install flow. The database
 * column records the requested state for the UI. On failure the old state is
 * kept.
 */
class Http2Service
{
    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $enabled): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change HTTP/2 for the panel site');
        }

        $previous = (bool) $site->http2;

        try {
            $ok = $this->daemon->setHttp2($site->username, $enabled);
        } catch (\Throwable $e) {
            Log::error('Http2Service: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('Http2Service: daemon rejected HTTP/2 change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['http2' => $enabled]);
        AuditService::logUpdate($site, [
            'http2' => $previous,
        ], 'Site HTTP/2 '.($enabled ? 'enabled' : 'disabled'));

        return true;
    }
}
