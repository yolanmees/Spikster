<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Stores CORS rules per site and pushes them to the nginx daemon.
 *
 * A rule has a list of allowed origins and a list of allowed methods. Origins
 * are exact URLs or the wildcard. Methods are plain HTTP method names. The
 * daemon writes marked add_header lines to both the HTTP and TLS vhost. The
 * database is updated only after the daemon reports success.
 *
 * @phpstan-type CorsRule array{origins: list<string>, methods: list<string>}
 */
class CorsService
{
    public const MAX_ORIGINS = 20;

    public const MAX_METHODS = 8;

    private const ORIGIN_PATTERN = '/^(https?:\/\/[A-Za-z0-9.\-:\[\]]+|\*)$/';

    private const METHOD_PATTERN = '/^[A-Z]{3,10}$/';

    /** @var list<string> */
    private const ALLOWED_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'];

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Replace the CORS rule for a site. An empty rule removes all CORS headers.
     *
     * @param  array<mixed>  $origins
     * @param  array<mixed>  $methods
     */
    public function save(Site $site, array $origins, array $methods): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change CORS for the panel site');
        }

        $rule = self::normalize($origins, $methods);
        $previous = self::rules($site);

        try {
            $ok = $this->daemon->setCors($site->username, $rule['origins'], $rule['methods']);
        } catch (\Throwable $e) {
            Log::error('CorsService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('CorsService: daemon rejected CORS change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['cors' => $rule === ['origins' => [], 'methods' => []] ? null : $rule]);
        AuditService::logUpdate($site, [
            'cors' => $previous,
        ], 'Site CORS rules updated');

        return true;
    }

    /**
     * Return the saved rule, ignoring broken or unsafe stored entries.
     *
     * @return CorsRule
     */
    public static function rules(Site $site): array
    {
        $stored = $site->cors;

        if (! is_array($stored)) {
            return ['origins' => [], 'methods' => []];
        }

        $origins = $stored['origins'] ?? [];
        $methods = $stored['methods'] ?? [];

        if (! is_array($origins) || ! is_array($methods)) {
            return ['origins' => [], 'methods' => []];
        }

        $cleanOrigins = [];
        foreach ($origins as $origin) {
            if (is_string($origin)
                && preg_match(self::ORIGIN_PATTERN, $origin)
                && ! in_array($origin, $cleanOrigins, true)
                && count($cleanOrigins) < self::MAX_ORIGINS) {
                $cleanOrigins[] = $origin;
            }
        }

        if (in_array('*', $cleanOrigins, true) && count($cleanOrigins) > 1) {
            $cleanOrigins = ['*'];
        }

        $cleanMethods = [];
        foreach ($methods as $method) {
            if (is_string($method) && in_array($method, self::ALLOWED_METHODS, true) && ! in_array($method, $cleanMethods, true)) {
                $cleanMethods[] = $method;
            }
        }

        return ['origins' => $cleanOrigins, 'methods' => array_slice($cleanMethods, 0, self::MAX_METHODS)];
    }

    /**
     * Validate and normalize user input before it reaches the daemon.
     *
     * @param  array<mixed>  $origins
     * @param  array<mixed>  $methods
     * @return CorsRule
     */
    public static function normalize(array $origins, array $methods): array
    {
        if (! array_is_list($origins) || ! array_is_list($methods)) {
            throw new \InvalidArgumentException('Origins and methods must be lists');
        }

        if (count($origins) > self::MAX_ORIGINS) {
            throw new \InvalidArgumentException('Too many origins. Maximum is '.self::MAX_ORIGINS.'.');
        }

        if (count($methods) > self::MAX_METHODS) {
            throw new \InvalidArgumentException('Too many methods. Maximum is '.self::MAX_METHODS.'.');
        }

        $cleanOrigins = [];
        foreach ($origins as $origin) {
            if (! is_string($origin)) {
                throw new \InvalidArgumentException('Each origin must be text');
            }

            $origin = trim($origin);
            if (! preg_match(self::ORIGIN_PATTERN, $origin)) {
                throw new \InvalidArgumentException("Invalid origin: {$origin}");
            }
            if ($origin !== '*' && in_array('*', $origins, true)) {
                throw new \InvalidArgumentException('A wildcard origin cannot be combined with other origins');
            }
            if (in_array($origin, $cleanOrigins, true)) {
                throw new \InvalidArgumentException("Duplicate origin: {$origin}");
            }

            $cleanOrigins[] = $origin;
        }

        $cleanMethods = [];
        foreach ($methods as $method) {
            if (! is_string($method)) {
                throw new \InvalidArgumentException('Each method must be text');
            }

            $method = strtoupper(trim($method));
            if (! preg_match(self::METHOD_PATTERN, $method) || ! in_array($method, self::ALLOWED_METHODS, true)) {
                throw new \InvalidArgumentException("Invalid method: {$method}");
            }
            if (in_array($method, $cleanMethods, true)) {
                throw new \InvalidArgumentException("Duplicate method: {$method}");
            }

            $cleanMethods[] = $method;
        }

        return ['origins' => $cleanOrigins, 'methods' => $cleanMethods];
    }

    /**
     * Format the allowed origins for one nginx add_header line.
     *
     * @param  list<string>  $origins
     */
    public static function originHeader(array $origins): string
    {
        if ($origins === []) {
            return '*';
        }

        return implode(', ', $origins);
    }

    /**
     * Format the allowed methods for one nginx add_header line.
     *
     * @param  list<string>  $methods
     */
    public static function methodHeader(array $methods): string
    {
        return $methods === [] ? 'GET, POST, OPTIONS' : implode(', ', $methods);
    }
}
