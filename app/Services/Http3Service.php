<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls HTTP/3 on the TLS vhost of a hosted site.
 *
 * The column records the requested state for the UI. The daemon only accepts
 * the change when nginx passes its config test, so a failed update keeps the
 * old state on both sides.
 */
class Http3Service
{
    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $enabled): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change HTTP/3 for the panel site');
        }

        $previous = (bool) $site->http3;

        try {
            $ok = $this->daemon->setHttp3($site->username, $enabled);
        } catch (\Throwable $e) {
            Log::error('Http3Service: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('Http3Service: daemon rejected HTTP/3 change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['http3' => $enabled]);
        AuditService::logUpdate($site, [
            'http3' => $previous,
        ], 'Site HTTP/3 '.($enabled ? 'enabled' : 'disabled'));

        return true;
    }
}
