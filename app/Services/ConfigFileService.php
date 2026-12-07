<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Reads and writes the two app level config files in a site web folder.
 *
 * nginx does not read these files. Apps such as WordPress do use .htaccess,
 * and IIS apps use web.config when a site is moved to another server. Only
 * those two names are allowed and every edit stays inside the document root.
 * A failed write never replaces the old file.
 */
class ConfigFileService
{
    /** @var list<string> */
    public const FILES = ['.htaccess', 'web.config'];

    public const MAX_BYTES = 65536;

    public const BACKUP_SUFFIX = '.spikster-backup';

    public function __construct(protected string $baseDir = '/home') {}

    /** Accept only the two known file names. */
    public static function fileName(string $name): string
    {
        $name = strtolower(trim($name));

        if (! in_array($name, self::FILES, true)) {
            throw new \InvalidArgumentException('Only .htaccess and web.config can be edited here');
        }

        return $name;
    }

    /** Build the path inside the site document root. */
    public function path(Site $site, string $name): string
    {
        $name = self::fileName($name);

        if (! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $site->username)) {
            throw new \InvalidArgumentException('Invalid site user name');
        }

        $root = DocumentRootService::normalize($site->basepath);

        return $this->baseDir.'/'.$site->username.'/web'.$root.'/'.$name;
    }

    /** Return an empty string when the file does not exist yet. */
    public function read(Site $site, string $name): string
    {
        $path = $this->path($site, $name);

        if (! is_file($path)) {
            return '';
        }

        $size = filesize($path);
        if ($size === false || $size > self::MAX_BYTES) {
            throw new \RuntimeException('This config file is too large to edit here');
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException('Could not read this config file');
        }

        return $content;
    }

    /**
     * Replace a config file in one step. The old file is kept as a backup and
     * is restored by the panel if the new file cannot be written.
     */
    public function write(Site $site, string $name, string $content): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot edit config files for the panel site');
        }

        $name = self::fileName($name);

        if (strlen($content) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Config file is too large. Maximum is '.self::MAX_BYTES.' bytes');
        }
        if (str_contains($content, "\0")) {
            throw new \InvalidArgumentException('Config file cannot contain null bytes');
        }

        $path = $this->path($site, $name);
        $dir = dirname($path);

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            Log::error('ConfigFileService: could not create site folder', ['path' => $dir]);

            return false;
        }

        $previous = $this->read($site, $name);

        if (is_file($path)) {
            $backup = $this->backupPath($site, $name);
            if (@file_put_contents($backup, $previous, LOCK_EX) === false) {
                Log::error('ConfigFileService: could not write backup', ['path' => $backup]);

                return false;
            }
        }

        $tmp = $path.'.spikster-tmp-'.bin2hex(random_bytes(4));

        if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
            @unlink($tmp);

            return false;
        }
        if (! @chmod($tmp, 0644)) {
            @unlink($tmp);

            return false;
        }
        if (! @rename($tmp, $path)) {
            @unlink($tmp);

            return false;
        }

        AuditService::log('update', $site, 'Site '.$name.' saved', [
            'size' => strlen($previous),
        ], [
            'size' => strlen($content),
        ]);

        return true;
    }

    /** True when an older version of this config file was saved. */
    public function hasBackup(Site $site, string $name): bool
    {
        return is_file($this->backupPath($site, $name));
    }

    /**
     * Put the saved version back. The version that was live becomes the new
     * saved version, so a restore can be undone from the panel as well.
     */
    public function restore(Site $site, string $name): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot edit config files for the panel site');
        }

        $name = self::fileName($name);
        $backup = $this->backupPath($site, $name);

        if (! is_file($backup)) {
            return false;
        }

        $size = filesize($backup);
        if ($size === false || $size > self::MAX_BYTES) {
            throw new \RuntimeException('This saved config file is too large to restore');
        }

        $content = file_get_contents($backup);
        if ($content === false) {
            throw new \RuntimeException('Could not read the saved config file');
        }

        return $this->write($site, $name, $content);
    }

    private function backupPath(Site $site, string $name): string
    {
        return $this->path($site, $name).self::BACKUP_SUFFIX;
    }
}
