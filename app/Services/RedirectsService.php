<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Stores per site URL redirects and pushes them to the nginx daemon.
 *
 * A rule has a source path, a target path or URL, and a status code of 301
 * (permanent) or 302 (temporary). A source ending in a star also matches the
 * rest of the path. The original query is always preserved by nginx. The
 * database is updated only after the daemon reports success.
 *
 * @phpstan-type RedirectRule array{source: string, target: string, type: int}
 */
class RedirectsService
{
    public const MAX_RULES = 50;

    private const SOURCE_PATTERN = '#^/[A-Za-z0-9._~%/-]{0,254}\*?$#';

    private const TARGET_PATTERN = '#^(?:/|https?://)[A-Za-z0-9._~%/:&=+@-]{0,499}$#';

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Replace all redirects for a site. An empty list removes every rule.
     *
     * @param  array<mixed>  $rules
     */
    public function save(Site $site, array $rules): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change redirects for the panel site');
        }

        $normalized = self::normalize($rules);
        $previous = self::rules($site);

        try {
            $ok = $this->daemon->setRedirects($site->username, $normalized);
        } catch (\Throwable $e) {
            Log::error('RedirectsService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('RedirectsService: daemon rejected redirect change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['redirects' => $normalized]);
        AuditService::logUpdate($site, [
            'redirects' => $previous,
        ], 'Site URL redirects updated');

        return true;
    }

    /**
     * Return the saved rules, ignoring broken or unsafe stored entries.
     *
     * @return list<RedirectRule>
     */
    public static function rules(Site $site): array
    {
        $stored = $site->redirects;

        if (! is_array($stored)) {
            return [];
        }

        $result = [];
        $seen = [];

        foreach ($stored as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $source = $rule['source'] ?? null;
            $target = $rule['target'] ?? null;
            $type = $rule['type'] ?? null;

            if (! is_string($source) || ! is_string($target) || ! is_numeric($type)) {
                continue;
            }

            $code = (int) $type;
            if (! in_array($code, [301, 302], true) || isset($seen[$source])) {
                continue;
            }
            if (! preg_match(self::SOURCE_PATTERN, $source) || ! preg_match(self::TARGET_PATTERN, $target)) {
                continue;
            }

            $seen[$source] = true;
            $result[] = [
                'source' => $source,
                'target' => $target,
                'type' => $code,
            ];
        }

        return $result;
    }

    /**
     * Validate and normalize user input before it reaches the daemon.
     *
     * @param  array<mixed>  $rules
     * @return list<RedirectRule>
     */
    public static function normalize(array $rules): array
    {
        if (! array_is_list($rules)) {
            throw new \InvalidArgumentException('Redirect rules must be a list');
        }

        if (count($rules) > self::MAX_RULES) {
            throw new \InvalidArgumentException('Too many redirect rules. Maximum is '.self::MAX_RULES.'.');
        }

        $result = [];
        $seen = [];

        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                throw new \InvalidArgumentException('Each redirect rule must be an object');
            }

            $source = $rule['source'] ?? null;
            $target = $rule['target'] ?? null;
            $type = $rule['type'] ?? null;

            if (! is_string($source) || ! is_string($target)) {
                throw new \InvalidArgumentException('A redirect needs a source and a target');
            }

            $source = trim($source);
            $target = trim($target);
            $code = is_numeric($type) ? (int) $type : 0;

            if (! preg_match(self::SOURCE_PATTERN, $source)) {
                throw new \InvalidArgumentException("Invalid redirect source: {$source}");
            }
            if (! preg_match(self::TARGET_PATTERN, $target)) {
                throw new \InvalidArgumentException("Invalid redirect target: {$target}");
            }
            if (! in_array($code, [301, 302], true)) {
                throw new \InvalidArgumentException('Redirect type must be 301 or 302');
            }
            if (isset($seen[$source])) {
                throw new \InvalidArgumentException("Duplicate redirect source: {$source}");
            }

            $seen[$source] = true;
            $result[] = [
                'source' => $source,
                'target' => $target,
                'type' => $code,
            ];
        }

        return $result;
    }
}
