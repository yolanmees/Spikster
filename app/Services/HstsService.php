<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the HSTS response header for a hosted site.
 *
 * The daemon adds the header to the TLS vhost only. A null max age means the
 * default of one year. The database columns record the requested state for
 * the UI. On failure the old state is kept.
 */
class HstsService
{
    public const DEFAULT_MAX_AGE = 31536000;

    public const MAX_MAX_AGE = 31536000;

    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $enabled): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change HSTS for the panel site');
        }

        $previous = (bool) $site->hsts;

        if (! $this->apply($site, $enabled, $site->hsts_max_age ?? self::DEFAULT_MAX_AGE, 'HSTS change')) {
            return false;
        }

        $site->update(['hsts' => $enabled]);
        AuditService::logUpdate($site, [
            'hsts' => $previous,
        ], 'HSTS '.($enabled ? 'enabled' : 'disabled'));

        return true;
    }

    public function setMaxAge(Site $site, int $maxAge): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change HSTS for the panel site');
        }

        if ($maxAge < 0 || $maxAge > self::MAX_MAX_AGE) {
            throw new \InvalidArgumentException('HSTS max age must be between 0 and '.self::MAX_MAX_AGE);
        }

        $previous = $site->hsts_max_age;

        if (! $this->apply($site, (bool) $site->hsts, $maxAge, 'HSTS max age change')) {
            return false;
        }

        $site->update(['hsts_max_age' => $maxAge]);
        AuditService::logUpdate($site, [
            'hsts_max_age' => $previous,
        ], 'HSTS max age '.$maxAge.' seconds');

        return true;
    }

    private function apply(Site $site, bool $enabled, int $maxAge, string $action): bool
    {
        try {
            $ok = $this->daemon->setHsts($site->username, $enabled, $maxAge);
        } catch (\Throwable $e) {
            Log::error('HstsService: daemon call failed', [
                'site_id' => $site->site_id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('HstsService: daemon rejected '.$action, [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        return true;
    }
}
