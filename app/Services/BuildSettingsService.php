<?php

namespace App\Services;

use App\Models\Site;
use InvalidArgumentException;

/**
 * Stores the optional build command and publish directory of a site.
 *
 * Input is checked before it is saved and before it reaches the daemon.
 * Only simple relative paths and short plain commands are accepted.
 */
class BuildSettingsService
{
    public const MAX_COMMAND_LENGTH = 500;

    public const MAX_DIR_LENGTH = 255;

    public static function normalizeCommand(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException('Build command must be text.');
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > self::MAX_COMMAND_LENGTH) {
            throw new InvalidArgumentException('Build command is too long.');
        }

        foreach (["\n", "\r", ';', '|', '&', '`', '$', '>', '<'] as $blocked) {
            if (str_contains($value, $blocked)) {
                throw new InvalidArgumentException('Build command contains unsafe characters.');
            }
        }

        if (! preg_match('/^[a-zA-Z0-9 .\/_-]+(?: [a-zA-Z0-9 .\/_-]+)*$/', $value)) {
            throw new InvalidArgumentException('Build command has an invalid format.');
        }

        return $value;
    }

    public static function normalizeDir(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException('Publish directory must be text.');
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > self::MAX_DIR_LENGTH) {
            throw new InvalidArgumentException('Publish directory is too long.');
        }

        if (str_starts_with($value, '/') || str_contains($value, '..') || str_contains($value, "\0")) {
            throw new InvalidArgumentException('Publish directory must be a relative path inside the site.');
        }

        if (! preg_match('/^[a-zA-Z0-9._\/-]+$/', $value)) {
            throw new InvalidArgumentException('Publish directory has an invalid format.');
        }

        return $value;
    }

    /**
     * @return array{build_command: string|null, publish_dir: string|null}
     */
    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function normalizeAll(array $values): array
    {
        return [
            'build_command' => array_key_exists('build_command', $values)
                ? self::normalizeCommand($values['build_command'])
                : null,
            'publish_dir' => array_key_exists('publish_dir', $values)
                ? self::normalizeDir($values['publish_dir'])
                : null,
        ];
    }

    public function save(Site $site, ?string $command, ?string $dir): bool
    {
        $site->update([
            'build_command' => $command,
            'publish_dir' => $dir,
        ]);

        return true;
    }
}
