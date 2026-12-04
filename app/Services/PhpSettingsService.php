<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Stores PHP limits per site and pushes them to the PHP FPM pool.
 *
 * Values are checked against a fixed format before they reach the daemon or
 * the pool file. A bad value never touches the saved settings. The database
 * is written only after the daemon accepted the new pool.
 */
class PhpSettingsService
{
    /** @var list<string> */
    public const FIELDS = [
        'php_memory_limit',
        'php_upload_max_filesize',
        'php_max_execution_time',
        'php_max_input_vars',
        'php_post_max_size',
    ];

    /** @var array<string, string> */
    public const ALIASES = [
        'memory_limit' => 'php_memory_limit',
        'upload_max_filesize' => 'php_upload_max_filesize',
        'max_execution_time' => 'php_max_execution_time',
        'max_input_vars' => 'php_max_input_vars',
        'post_max_size' => 'php_post_max_size',
    ];

    /**
     * Normalize one value. Empty input means the PHP default.
     */
    public static function normalize(string $field, mixed $value): string
    {
        if (! in_array($field, self::FIELDS, true)) {
            throw new \InvalidArgumentException('Unknown PHP setting.');
        }

        if ($value === null) {
            return '';
        }

        if (! is_string($value) && ! is_int($value)) {
            throw new \InvalidArgumentException('Use a text value for this PHP setting.');
        }

        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        $pattern = match ($field) {
            'php_max_execution_time' => '/^[0-9]+$/',
            'php_max_input_vars' => '/^[0-9]+$/',
            default => '/^[0-9]+[KMG]?$/i',
        };

        if (preg_match($pattern, $value) !== 1) {
            throw new \InvalidArgumentException('Use a whole number, optionally followed by K, M or G.');
        }

        $value = $field === 'php_memory_limit' || $field === 'php_upload_max_filesize' || $field === 'php_post_max_size'
            ? strtoupper($value)
            : $value;

        if ($field === 'php_max_execution_time' && (int) $value < 10) {
            throw new \InvalidArgumentException('Execution time must be at least 10 seconds.');
        }

        if ($field === 'php_max_input_vars' && (int) $value < 100) {
            throw new \InvalidArgumentException('Max input vars must be at least 100.');
        }

        return $value;
    }

    /**
     * Normalize a submitted map. Only known fields are returned.
     *
     * @param  array<mixed>  $values
     * @return array<string, string>
     */
    public static function normalizeAll(array $values): array
    {
        $result = [];

        foreach ($values as $key => $value) {
            $field = self::ALIASES[$key] ?? $key;

            if (! in_array($field, self::FIELDS, true)) {
                throw new \InvalidArgumentException('Unknown PHP setting.');
            }

            $result[$field] = self::normalize($field, $value);
        }

        return $result;
    }

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Save all PHP settings for a site. An empty value removes the override.
     *
     * @param  array<mixed>  $values
     */
    public function save(Site $site, array $values): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change PHP settings for the panel site');
        }

        $normalized = self::normalizeAll($values);
        $previous = [];

        foreach (self::FIELDS as $field) {
            $previous[$field] = $site->{$field};
        }

        try {
            $ok = $this->daemon->updateSitePHPSettings($site, $normalized);
        } catch (\Throwable $e) {
            Log::error('PhpSettingsService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('PhpSettingsService: daemon rejected PHP settings change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $stored = [];
        foreach ($normalized as $key => $value) {
            $stored[$key] = $value === '' ? null : $value;
        }

        $site->update($stored);
        AuditService::logUpdate($site, [
            'php_settings' => $previous,
        ], 'Site PHP settings updated');

        return true;
    }
}
