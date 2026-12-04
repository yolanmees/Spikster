<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Reads the starter templates for new sites and applies their settings.
 *
 * Template values are strings because the Go daemon reads every socket
 * parameter as a string. A submitted value always wins over a template value.
 */
class SiteTemplateService
{
    /** @var list<string> */
    public const SETTINGS = [
        'php',
        'basepath',
        'php_memory_limit',
        'php_max_execution_time',
        'php_max_input_vars',
        'php_post_max_size',
        'nginx_upload_limit',
        'request_timeout',
    ];

    /** @var list<string> */
    public const PHP_VERSIONS = ['7.4', '8.0', '8.1', '8.2', '8.3', '8.4'];

    private const SIZE_PATTERN = '/^(?:[1-9][0-9]{0,3})[KMG]$/';

    /**
     * All templates that can be picked on the new site form.
     *
     * @return array<string, array{name: string, description: string, settings: array<string, string>}>
     */
    public function templates(): array
    {
        $stored = config('site-templates.templates', []);
        $result = [];

        if (! is_array($stored)) {
            return $result;
        }

        foreach ($stored as $key => $template) {
            if (! is_string($key) || ! is_array($template)) {
                continue;
            }

            $result[$key] = [
                'name' => is_string($template['name'] ?? null) ? $template['name'] : $key,
                'description' => is_string($template['description'] ?? null) ? $template['description'] : '',
                'settings' => $this->settings($key),
            ];
        }

        return $result;
    }

    /**
     * Validated settings for one template.
     *
     * @return array<string, string>
     */
    public function settings(string $key): array
    {
        $stored = config('site-templates.templates', []);

        if (! is_array($stored) || ! isset($stored[$key]) || ! is_array($stored[$key])) {
            throw new InvalidArgumentException("Unknown site template: {$key}");
        }

        $raw = $stored[$key]['settings'] ?? [];
        if (! is_array($raw)) {
            throw new InvalidArgumentException("Invalid settings in site template: {$key}");
        }

        $settings = [];
        foreach (self::SETTINGS as $field) {
            if (! array_key_exists($field, $raw)) {
                continue;
            }

            $settings[$field] = $this->validate($field, $raw[$field], $key);
        }

        return $settings;
    }

    /**
     * Fill missing creation values from a template. Submitted values win.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function apply(string $key, array $data): array
    {
        if ($key === '') {
            return $data;
        }

        return $this->applySettings($this->settings($key), $data);
    }

    /**
     * Fill missing creation values from an explicit settings map.
     *
     * Custom templates are stored in the database, not in config, so they
     * cannot be looked up by key. Passing the settings directly keeps one
     * apply path for both starter and custom templates.
     *
     * @param  array<string, string>  $settings
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function applySettings(array $settings, array $data): array
    {
        foreach ($settings as $field => $value) {
            if (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
                $data[$field] = $value;
            }
        }

        return $data;
    }

    /**
     * Validate a settings map from a user saved template.
     *
     * Only known fields are kept. Unknown fields are ignored so stored
     * templates from an older version cannot inject new settings.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, string>
     */
    public function validateSettings(array $settings): array
    {
        $validated = [];

        foreach (self::SETTINGS as $field) {
            if (! array_key_exists($field, $settings)) {
                continue;
            }

            $validated[$field] = $this->validate($field, $settings[$field], 'custom');
        }

        return $validated;
    }

    private function validate(string $field, mixed $value, string $key): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException("Invalid {$field} in site template: {$key}");
        }

        $valid = match ($field) {
            'php' => in_array($value, self::PHP_VERSIONS, true),
            'basepath' => str_starts_with($value, '/') && strlen($value) <= 255 && ! preg_match('/\s/', $value),
            'php_memory_limit', 'php_post_max_size', 'nginx_upload_limit' => (bool) preg_match(self::SIZE_PATTERN, $value),
            'php_max_execution_time' => ctype_digit($value) && (int) $value >= 1 && (int) $value <= 300,
            'php_max_input_vars' => ctype_digit($value) && (int) $value >= 100 && (int) $value <= 100000,
            'request_timeout' => ctype_digit($value) && (int) $value >= 10 && (int) $value <= 300,
            default => false,
        };

        if (! $valid) {
            throw new InvalidArgumentException("Invalid {$field} in site template: {$key}");
        }

        return $value;
    }
}
