<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the minimum TLS version for a hosted site.
 *
 * A null version means the nginx default. The daemon writes the protocol
 * rule to the TLS vhosts only. The database column records the requested
 * state for the UI. On failure the old state is kept.
 */
class TlsVersionService
{
    public const VERSIONS = ['1.2', '1.3'];

    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, ?string $version): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change TLS version for the panel site');
        }

        if ($version !== null && ! in_array($version, self::VERSIONS, true)) {
            throw new \InvalidArgumentException('Unsupported TLS version');
        }

        $previous = $site->min_tls_version;

        try {
            $ok = $this->daemon->setMinTlsVersion($site->username, $version);
        } catch (\Throwable $e) {
            Log::error('TlsVersionService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('TlsVersionService: daemon rejected TLS version change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['min_tls_version' => $version]);
        AuditService::logUpdate($site, [
            'min_tls_version' => $previous,
        ], 'Minimum TLS version '.($version ?? 'reset to default'));

        return true;
    }
}
