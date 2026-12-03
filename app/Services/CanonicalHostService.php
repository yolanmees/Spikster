<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the preferred domain form for a site, with www or without www.
 *
 * Only the matching www variant is redirected, so aliases keep working. The
 * daemon edits the nginx vhost. The database column records the choice only
 * after the daemon reports success.
 */
class CanonicalHostService
{
    public const MODES = ['www', 'bare'];

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Resolve the canonical host for a mode. Null means no preference.
     */
    public static function hostFor(Site $site, ?string $mode): ?string
    {
        if ($mode === null || $mode === '') {
            return null;
        }

        if (! in_array($mode, self::MODES, true)) {
            throw new \InvalidArgumentException('Preferred domain must be www, bare or none');
        }

        $host = strtolower(trim($site->domain));
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        if ($host === '' || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new \InvalidArgumentException('The site domain is not valid for a preferred host');
        }

        return $mode === 'www' ? 'www.'.$host : $host;
    }

    /**
     * Save the preference and push the nginx rule to the daemon.
     */
    public function set(Site $site, ?string $mode): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change preferred domain for the panel site');
        }

        $mode = ($mode === null || $mode === '') ? null : $mode;
        $host = self::hostFor($site, $mode);
        $previous = $site->canonical_mode;

        try {
            $ok = $this->daemon->setCanonicalHost($site->username, $host ?? '');
        } catch (\Throwable $e) {
            Log::error('CanonicalHostService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('CanonicalHostService: daemon rejected preferred domain change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['canonical_mode' => $mode]);
        AuditService::logUpdate($site, [
            'canonical_mode' => $previous,
        ], 'Preferred domain '.($mode ?? 'reset'));

        return true;
    }
}
