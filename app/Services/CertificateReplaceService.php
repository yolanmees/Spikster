<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Replaces a site certificate with a freshly issued one.
 *
 * The daemon runs certbot with force renewal and keeps nginx available.
 * The cached certificate view is cleared only after the daemon succeeds.
 */
class CertificateReplaceService
{
    public function __construct(protected DaemonService $daemon) {}

    public function replace(Site $site): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot replace the panel certificate');
        }

        try {
            $ok = $this->daemon->replaceSSL($site->username, $site->domain);
        } catch (\Throwable $e) {
            Log::error('CertificateReplaceService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('CertificateReplaceService: daemon rejected certificate replace', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        Cache::forget("ssl_cert_{$site->domain}");
        AuditService::log('update', $site, 'Site certificate replaced');

        return true;
    }
}
