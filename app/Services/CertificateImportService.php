<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Installs a user supplied certificate for a hosted site.
 *
 * The daemon checks the PEM blocks, the domain and the private key before it
 * writes anything. The old certificate stays in place when the daemon fails.
 */
class CertificateImportService
{
    public function __construct(protected DaemonService $daemon) {}

    public function import(Site $site, string $certificate, string $chain, string $privateKey): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot import a certificate for the panel site');
        }

        try {
            $ok = $this->daemon->installCustomSSL(
                $site->username,
                $site->domain,
                $certificate,
                $chain,
                $privateKey
            );
        } catch (\Throwable $e) {
            Log::error('CertificateImportService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('CertificateImportService: daemon rejected certificate import', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        Cache::forget("ssl_cert_{$site->domain}");
        AuditService::log('update', $site, 'Site certificate imported');

        return true;
    }
}
