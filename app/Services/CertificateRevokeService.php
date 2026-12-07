<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Revokes a site certificate and issues a fresh one through the daemon.
 *
 * The daemon calls certbot revoke first, then force renews the certificate
 * so the site keeps HTTPS. The cached certificate view is cleared only after
 * the daemon reports success.
 */
class CertificateRevokeService
{
    public function __construct(protected DaemonService $daemon) {}

    public function revoke(Site $site): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot revoke the panel certificate');
        }

        try {
            $ok = $this->daemon->revokeSSL($site->username, $site->domain);
        } catch (\Throwable $e) {
            Log::error('CertificateRevokeService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('CertificateRevokeService: daemon rejected certificate revoke', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        Cache::forget("ssl_cert_{$site->domain}");
        AuditService::log('update', $site, 'Site certificate revoked and reissued');

        return true;
    }
}
