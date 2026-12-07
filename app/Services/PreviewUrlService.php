<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Gives a site a temporary preview URL before its DNS points to the server.
 *
 * The URL uses the server IP and a dedicated nginx port. There is no TLS and
 * no domain involved, so the site can be checked while DNS still points
 * elsewhere. The daemon owns the vhost. The database only records the port
 * after the daemon reports success.
 */
class PreviewUrlService
{
    public const PORT_BASE = 8100;

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Each saved site gets its own stable preview port.
     */
    public static function portFor(Site $site): int
    {
        if (! $site->exists) {
            throw new \RuntimeException('Save the site before creating a preview URL');
        }

        $port = self::PORT_BASE + (int) $site->id;

        if ($port > 65535) {
            throw new \RuntimeException('No preview port available for this site');
        }

        return $port;
    }

    /**
     * The full preview URL, or null when preview is off or the server has no IP.
     */
    public static function urlFor(Site $site): ?string
    {
        $port = $site->preview_port;

        if (! is_numeric($port)) {
            return null;
        }

        $port = (int) $port;
        $ip = $site->server?->ip;

        if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $host = str_contains($ip, ':') ? '['.$ip.']' : $ip;

        return "http://{$host}:{$port}/";
    }

    /**
     * Turn the preview vhost on.
     */
    public function enable(Site $site): bool
    {
        $this->guard($site);

        $port = self::portFor($site);
        $previous = $site->preview_port;

        if (! $this->push($site, $port)) {
            return false;
        }

        $site->update(['preview_port' => $port]);
        AuditService::logUpdate($site, [
            'preview_port' => $previous,
        ], 'Site preview URL enabled');

        return true;
    }

    /**
     * Turn the preview vhost off. Safe to call when it is already off.
     */
    public function disable(Site $site): bool
    {
        $this->guard($site);

        if ($site->preview_port === null) {
            return true;
        }

        $previous = $site->preview_port;

        if (! $this->push($site, 0)) {
            return false;
        }

        $site->update(['preview_port' => null]);
        AuditService::logUpdate($site, [
            'preview_port' => $previous,
        ], 'Site preview URL disabled');

        return true;
    }

    private function guard(Site $site): void
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot create a preview URL for the panel site');
        }
    }

    private function push(Site $site, int $port): bool
    {
        try {
            $ok = $this->daemon->setPreview($site->username, (string) $site->php, (string) ($site->basepath ?? ''), $port);
        } catch (\Throwable $e) {
            Log::error('PreviewUrlService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('PreviewUrlService: daemon rejected preview change', [
                'site_id' => $site->site_id,
            ]);
        }

        return $ok;
    }
}
