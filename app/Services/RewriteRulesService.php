<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Stores safe rewrite rules per site and pushes them to the nginx daemon.
 *
 * A rule sends one request path to one target path. Both paths are checked so
 * no nginx directive or variable can be injected through the socket call. The
 * database is updated only after the daemon reports success.
 *
 * @phpstan-type RewriteRule array{source: string, target: string}
 */
class RewriteRulesService
{
    public const MAX_RULES = 20;

    private const PATH_PATTERN = '#^/[A-Za-z0-9._~/?=&%+-]*$#';

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Return saved rewrite rules, ignoring broken or unsafe stored entries.
     *
     * @return list<RewriteRule>
     */
    public static function rules(Site $site): array
    {
        $stored = $site->rewrite_rules;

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

            if (! is_string($source) || ! is_string($target)) {
                continue;
            }

            $key = strtolower($source);
            if (isset($seen[$key])) {
                continue;
            }
            if (! preg_match(self::PATH_PATTERN, $source) || ! preg_match(self::PATH_PATTERN, $target)) {
                continue;
            }

            $seen[$key] = true;
            $result[] = ['source' => $source, 'target' => $target];
        }

        return $result;
    }

    /**
     * Validate and normalize user input before it reaches the daemon.
     *
     * @param  array<mixed>  $rules
     * @return list<RewriteRule>
     */
    public static function normalize(array $rules): array
    {
        if (! array_is_list($rules)) {
            throw new \InvalidArgumentException('Rewrite rules must be a list');
        }

        if (count($rules) > self::MAX_RULES) {
            throw new \InvalidArgumentException('Too many rewrite rules. Maximum is '.self::MAX_RULES.'.');
        }

        $result = [];
        $seen = [];

        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                throw new \InvalidArgumentException('Each rewrite rule must be an object');
            }

            $source = $rule['source'] ?? null;
            $target = $rule['target'] ?? null;

            if (! is_string($source) || ! is_string($target)) {
                throw new \InvalidArgumentException('A rewrite rule needs a source and a target');
            }

            $source = trim($source);
            $target = trim($target);
            $key = strtolower($source);

            if (! preg_match(self::PATH_PATTERN, $source)) {
                throw new \InvalidArgumentException("Invalid source path: {$source}");
            }
            if (! preg_match(self::PATH_PATTERN, $target)) {
                throw new \InvalidArgumentException("Invalid target path: {$target}");
            }
            if ($source === $target) {
                throw new \InvalidArgumentException("Source and target must differ: {$source}");
            }
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException("Duplicate source path: {$source}");
            }

            $seen[$key] = true;
            $result[] = ['source' => $source, 'target' => $target];
        }

        return $result;
    }

    /**
     * Replace all rewrite rules for a site. An empty list removes every rule.
     *
     * @param  array<mixed>  $rules
     */
    public function save(Site $site, array $rules): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change rewrite rules for the panel site');
        }

        $normalized = self::normalize($rules);
        $previous = self::rules($site);

        try {
            $ok = $this->daemon->setRewriteRules($site->username, $normalized);
        } catch (\Throwable $e) {
            Log::error('RewriteRulesService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('RewriteRulesService: daemon rejected rewrite rule change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['rewrite_rules' => $normalized]);
        AuditService::logUpdate($site, [
            'rewrite_rules' => $previous,
        ], 'Site rewrite rules updated');

        return true;
    }
}
