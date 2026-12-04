<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Stores a small set of extra nginx directives per site and pushes them to the daemon.
 *
 * Only the fixed list below can be set. Values are plain text checked against
 * a strict pattern for their directive, so no nginx syntax or variable can be
 * injected through the panel or the API. The database is updated only after
 * the daemon and nginx accept the new config.
 *
 * @phpstan-type DirectiveRule array{directive: string, value: string}
 */
class NginxDirectivesService
{
    public const MAX_DIRECTIVES = 20;

    /** @var array<string, string> */
    public const ALLOWED = [
        'client_max_body_size' => '/^[0-9]+[kKmMgG]?$/',
        'proxy_read_timeout' => '/^[0-9]+[sm]?$/',
        'proxy_send_timeout' => '/^[0-9]+[sm]?$/',
        'send_timeout' => '/^[0-9]+[sm]?$/',
        'keepalive_timeout' => '/^[0-9]+[sm]?$/',
        'types_hash_max_size' => '/^[0-9]+[kKmMgG]?$/',
        'server_tokens' => '/^(?:on|off|build)$/',
        'autoindex' => '/^(?:on|off)$/',
    ];

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Replace all extra directives for a site. An empty list removes every rule.
     *
     * @param  array<mixed>  $rules
     */
    public function save(Site $site, array $rules): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change directives for the panel site');
        }

        $normalized = self::normalize($rules);
        $previous = self::rules($site);

        try {
            $ok = $this->daemon->setNginxDirectives($site->username, $normalized);
        } catch (\Throwable $e) {
            Log::error('NginxDirectivesService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('NginxDirectivesService: daemon rejected directive change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['nginx_directives' => $normalized]);
        AuditService::logUpdate($site, [
            'nginx_directives' => $previous,
        ], 'Site nginx directives updated');

        return true;
    }

    /**
     * Return saved directives, ignoring broken or unsafe stored entries.
     *
     * @return list<DirectiveRule>
     */
    public static function rules(Site $site): array
    {
        $stored = $site->nginx_directives;

        if (! is_array($stored)) {
            return [];
        }

        $result = [];
        $seen = [];

        foreach ($stored as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $directive = $rule['directive'] ?? null;
            $value = $rule['value'] ?? null;

            if (! is_string($directive) || ! is_string($value)) {
                continue;
            }
            if (! self::valid($directive, $value) || isset($seen[$directive])) {
                continue;
            }

            $seen[$directive] = true;
            $result[] = ['directive' => $directive, 'value' => $value];
        }

        return $result;
    }

    /**
     * Validate and normalize user input before it reaches the daemon.
     *
     * @param  array<mixed>  $rules
     * @return list<DirectiveRule>
     */
    public static function normalize(array $rules): array
    {
        if (! array_is_list($rules)) {
            throw new \InvalidArgumentException('Directives must be a list');
        }

        if (count($rules) > self::MAX_DIRECTIVES) {
            throw new \InvalidArgumentException('Too many directives. Maximum is '.self::MAX_DIRECTIVES.'.');
        }

        $result = [];
        $seen = [];

        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                throw new \InvalidArgumentException('Each directive must be an object');
            }

            $directive = $rule['directive'] ?? null;
            $value = $rule['value'] ?? null;

            if (! is_string($directive) || ! is_string($value)) {
                throw new \InvalidArgumentException('A directive needs a name and a value');
            }

            $directive = trim($directive);
            $value = trim($value);

            if (! self::valid($directive, $value)) {
                throw new \InvalidArgumentException("Directive {$directive} or its value is not allowed");
            }
            if (isset($seen[$directive])) {
                throw new \InvalidArgumentException("Duplicate directive: {$directive}");
            }

            $seen[$directive] = true;
            $result[] = ['directive' => $directive, 'value' => $value];
        }

        return $result;
    }

    /** @return list<string> */
    public static function directives(): array
    {
        return array_keys(self::ALLOWED);
    }

    private static function valid(string $directive, string $value): bool
    {
        $pattern = self::ALLOWED[$directive] ?? null;

        return $pattern !== null && preg_match($pattern, $value) === 1;
    }
}
