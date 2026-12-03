<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Stores custom MIME type mappings per site and pushes them to the nginx daemon.
 *
 * A rule maps a file extension to a MIME type. The daemon keeps the default
 * nginx mime.types file and adds these mappings on top, so unknown extensions
 * keep their normal type. The database is updated only after the daemon reports
 * success.
 *
 * @phpstan-type MimeRule array{extension: string, type: string}
 */
class MimeTypesService
{
    public const MAX_TYPES = 20;

    private const EXTENSION_PATTERN = '/^[A-Za-z0-9_-]{1,32}$/';

    private const TYPE_PATTERN = '#^[A-Za-z0-9][A-Za-z0-9+._-]{0,127}/[A-Za-z0-9][A-Za-z0-9+._-]{0,127}$#';

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Replace all custom MIME types for a site. An empty list removes every rule.
     *
     * @param  array<mixed>  $rules
     */
    public function save(Site $site, array $rules): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change MIME types for the panel site');
        }

        $normalized = self::normalize($rules);
        $previous = self::rules($site);

        try {
            $ok = $this->daemon->setMimeTypes($site->username, $normalized);
        } catch (\Throwable $e) {
            Log::error('MimeTypesService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('MimeTypesService: daemon rejected MIME type change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['mime_types' => $normalized]);
        AuditService::logUpdate($site, [
            'mime_types' => $previous,
        ], 'Site MIME types updated');

        return true;
    }

    /**
     * Return saved MIME types, ignoring broken or unsafe stored entries.
     *
     * @return list<MimeRule>
     */
    public static function rules(Site $site): array
    {
        $stored = $site->mime_types;

        if (! is_array($stored)) {
            return [];
        }

        $result = [];
        $seen = [];

        foreach ($stored as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $extension = $rule['extension'] ?? null;
            $type = $rule['type'] ?? null;

            if (! is_string($extension) || ! is_string($type)) {
                continue;
            }

            $key = strtolower($extension);
            if (isset($seen[$key])) {
                continue;
            }
            if (! preg_match(self::EXTENSION_PATTERN, $extension) || ! preg_match(self::TYPE_PATTERN, $type)) {
                continue;
            }

            $seen[$key] = true;
            $result[] = ['extension' => $extension, 'type' => $type];
        }

        return $result;
    }

    /**
     * Validate and normalize user input before it reaches the daemon.
     *
     * @param  array<mixed>  $rules
     * @return list<MimeRule>
     */
    public static function normalize(array $rules): array
    {
        if (! array_is_list($rules)) {
            throw new \InvalidArgumentException('MIME types must be a list');
        }

        if (count($rules) > self::MAX_TYPES) {
            throw new \InvalidArgumentException('Too many MIME types. Maximum is '.self::MAX_TYPES.'.');
        }

        $result = [];
        $seen = [];

        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                throw new \InvalidArgumentException('Each MIME type must be an object');
            }

            $extension = $rule['extension'] ?? null;
            $type = $rule['type'] ?? null;

            if (! is_string($extension) || ! is_string($type)) {
                throw new \InvalidArgumentException('A MIME type needs an extension and a type');
            }

            $extension = trim($extension);
            $type = trim($type);
            $key = strtolower($extension);

            if (! preg_match(self::EXTENSION_PATTERN, $extension)) {
                throw new \InvalidArgumentException("Invalid extension: {$extension}");
            }
            if (! preg_match(self::TYPE_PATTERN, $type)) {
                throw new \InvalidArgumentException("Invalid MIME type for {$extension}: {$type}");
            }
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException("Duplicate extension: {$extension}");
            }

            $seen[$key] = true;
            $result[] = ['extension' => $extension, 'type' => $type];
        }

        return $result;
    }
}
