<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Points a site at a local app through nginx.
 *
 * Only a local http or https host and port are accepted. The daemon writes a
 * marked nginx block in both vhosts and restores the old config if nginx
 * rejects the change. The database state is written only after the daemon
 * accepted the change.
 */
class ReverseProxyService
{
    /**
     * Validate a proxy target. An empty target clears the rule.
     */
    public function isValidTarget(string $target): bool
    {
        $target = trim($target);
        if ($target === '') {
            return true;
        }

        $parts = parse_url($target);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if (! $this->isLocalHost($host)) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }

        $path = $parts['path'] ?? '';
        if ($path !== '' && $path !== '/') {
            return false;
        }

        // parse_url only returns ports from 1 to 65535.
        return true;
    }

    public function set(Site $site, string $target): bool
    {
        $target = trim($target);
        if (! $this->isValidTarget($target)) {
            throw new \InvalidArgumentException('Invalid reverse proxy target');
        }

        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change the reverse proxy for the panel site');
        }

        $previous = ['proxy_target' => $site->proxy_target];

        try {
            $ok = $this->daemon->setReverseProxy($site->username, $target);
        } catch (\Throwable $e) {
            Log::error('ReverseProxyService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('ReverseProxyService: daemon rejected reverse proxy change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['proxy_target' => $target === '' ? null : $target]);
        AuditService::logUpdate(
            $site,
            $previous,
            $target === '' ? 'Site reverse proxy cleared' : 'Site reverse proxy set to '.$target
        );

        return true;
    }

    private function isLocalHost(string $host): bool
    {
        if (in_array($host, ['localhost', '::1'], true)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return str_starts_with($host, '127.');
    }

    public function __construct(protected DaemonService $daemon) {}
}
