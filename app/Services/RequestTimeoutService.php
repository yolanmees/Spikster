<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the nginx request timeout for one site.
 *
 * The daemon writes marked directives to the site vhost. Zero means the
 * nginx defaults apply. The database column is updated only after the daemon
 * reports success.
 */
class RequestTimeoutService
{
    /** @var array<string, int> */
    public const PRESETS = [
        'default' => 0,
        '60s' => 60,
        '120s' => 120,
        '300s' => 300,
    ];

    public const MIN_SECONDS = 10;

    public const MAX_SECONDS = 300;

    private const TIMEOUT_PATTERN = '/^[0-9]{1,3}s?$/';

    private const ERROR_MESSAGE = 'Use a whole number of seconds from 10 to 300.';

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Validate a timeout in seconds. An empty value means the nginx default.
     */
    public static function normalize(mixed $timeout): int
    {
        if ($timeout === null) {
            return 0;
        }

        $value = trim((string) $timeout);
        if ($value === '') {
            return 0;
        }

        if (! preg_match(self::TIMEOUT_PATTERN, $value)) {
            throw new \InvalidArgumentException(self::ERROR_MESSAGE);
        }

        $seconds = (int) rtrim($value, 's');
        if ($seconds < self::MIN_SECONDS || $seconds > self::MAX_SECONDS) {
            throw new \InvalidArgumentException(self::ERROR_MESSAGE);
        }

        return $seconds;
    }

    public function set(Site $site, mixed $timeout): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change the request timeout for the panel site');
        }

        $normalized = self::normalize($timeout);
        $previous = $site->request_timeout;

        if ($previous === $normalized) {
            return true;
        }

        try {
            $ok = $this->daemon->setRequestTimeout($site->username, $normalized);
        } catch (\Throwable $e) {
            Log::error('RequestTimeoutService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('RequestTimeoutService: daemon rejected change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['request_timeout' => $normalized === 0 ? null : $normalized]);
        AuditService::logUpdate($site, [
            'request_timeout' => $previous,
        ], 'Site request timeout updated');

        return true;
    }
}
