<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Stores custom response headers per site and pushes them to the nginx daemon.
 *
 * A header has a name and a value. Names follow the HTTP token rules. Values
 * are plain text without quotes, newlines or nginx variables so they can be
 * written safely into an add_header directive. The database is updated only
 * after the daemon reports success.
 *
 * @phpstan-type HeaderRule array{name: string, value: string}
 */
class HttpHeadersService
{
    public const MAX_HEADERS = 20;

    private const NAME_PATTERN = '/^[A-Za-z0-9!#%&\'*+.^_`|~-]{1,64}$/';

    private const VALUE_PATTERN = '/^[A-Za-z0-9 _.,:=+\/()*@<>\[\]|&!\'^%~?-]{1,255}$/';

    /** @var list<string> */
    private const RESERVED_NAMES = ['strict-transport-security'];

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Replace all custom headers for a site. An empty list removes every rule.
     *
     * @param  array<mixed>  $rules
     */
    public function save(Site $site, array $rules): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change headers for the panel site');
        }

        $normalized = self::normalize($rules);
        $previous = self::rules($site);

        try {
            $ok = $this->daemon->setHttpHeaders($site->username, $normalized);
        } catch (\Throwable $e) {
            Log::error('HttpHeadersService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('HttpHeadersService: daemon rejected header change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['http_headers' => $normalized]);
        AuditService::logUpdate($site, [
            'http_headers' => $previous,
        ], 'Site HTTP headers updated');

        return true;
    }

    /**
     * Return saved headers, ignoring broken or unsafe stored entries.
     *
     * @return list<HeaderRule>
     */
    public static function rules(Site $site): array
    {
        $stored = $site->http_headers;

        if (! is_array($stored)) {
            return [];
        }

        $result = [];
        $seen = [];

        foreach ($stored as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $name = $rule['name'] ?? null;
            $value = $rule['value'] ?? null;

            if (! is_string($name) || ! is_string($value)) {
                continue;
            }

            $key = strtolower($name);
            if (isset($seen[$key]) || in_array($key, self::RESERVED_NAMES, true)) {
                continue;
            }
            if (! preg_match(self::NAME_PATTERN, $name) || ! preg_match(self::VALUE_PATTERN, $value)) {
                continue;
            }

            $seen[$key] = true;
            $result[] = ['name' => $name, 'value' => $value];
        }

        return $result;
    }

    /**
     * Validate and normalize user input before it reaches the daemon.
     *
     * @param  array<mixed>  $rules
     * @return list<HeaderRule>
     */
    public static function normalize(array $rules): array
    {
        if (! array_is_list($rules)) {
            throw new \InvalidArgumentException('Headers must be a list');
        }

        if (count($rules) > self::MAX_HEADERS) {
            throw new \InvalidArgumentException('Too many headers. Maximum is '.self::MAX_HEADERS.'.');
        }

        $result = [];
        $seen = [];

        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                throw new \InvalidArgumentException('Each header must be an object');
            }

            $name = $rule['name'] ?? null;
            $value = $rule['value'] ?? null;

            if (! is_string($name) || ! is_string($value)) {
                throw new \InvalidArgumentException('A header needs a name and a value');
            }

            $name = trim($name);
            $value = trim($value);
            $key = strtolower($name);

            if (! preg_match(self::NAME_PATTERN, $name)) {
                throw new \InvalidArgumentException("Invalid header name: {$name}");
            }
            if (! preg_match(self::VALUE_PATTERN, $value)) {
                throw new \InvalidArgumentException("Invalid header value for {$name}");
            }
            if (in_array($key, self::RESERVED_NAMES, true)) {
                throw new \InvalidArgumentException("Header {$name} is managed by the security settings");
            }
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException("Duplicate header name: {$name}");
            }

            $seen[$key] = true;
            $result[] = ['name' => $name, 'value' => $value];
        }

        return $result;
    }
}
