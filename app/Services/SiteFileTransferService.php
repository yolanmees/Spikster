<?php

namespace App\Services;

use App\Models\Site;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Copies or moves one file between the web folders of two managed sites.
 * Both sides are checked before the write, and a failed write never removes
 * the source file. Directories, symlinks and oversized files are refused.
 */
class SiteFileTransferService
{
    /** Do not spend memory on very large files. */
    public const MAX_BYTES = 20971520;

    public function __construct(private string $allowedBase = '/home') {}

    /** Root directory this service may touch. */
    public function allowedBase(): string
    {
        return rtrim($this->allowedBase, '/');
    }

    /** Folder that holds the site files, with a strict user name. */
    public function siteRoot(Site $site): string
    {
        if (! preg_match('/^[A-Za-z0-9_-]{1,64}$/', (string) $site->username)) {
            throw new HttpException(422, 'Invalid site user name.');
        }

        return $this->allowedBase().'/'.$site->username.'/web'.DocumentRootService::normalize($site->basepath);
    }

    /**
     * Resolve a relative file path inside a site. The result must be a real
     * file below the site root, never a folder or a symlink to another place.
     */
    public function resolveFile(Site $site, string $relative): string
    {
        $relative = trim($relative, '/');

        if ($relative === '' || preg_match('#(^|/)\.\.(/|$)#', $relative) || str_contains($relative, '\\') || preg_match('/\s/', $relative)) {
            throw new HttpException(422, 'Use a file path inside this site without "..".');
        }

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/', $segment)) {
                throw new HttpException(422, 'Invalid file path.');
            }
        }

        $root = realpath($this->siteRoot($site)) ?: $this->siteRoot($site);
        $path = $root.'/'.$relative;
        $real = realpath($path) ?: '';

        if ($real === '' || ! str_starts_with($real, $root.'/') || is_link($path)) {
            throw new HttpException(422, 'The file must be inside this site.');
        }

        if (! is_file($real) || ! is_readable($real)) {
            throw new HttpException(422, 'The file does not exist or cannot be read.');
        }

        $size = @filesize($real);
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) {
            throw new HttpException(422, 'This file is too large to transfer here.');
        }

        return $real;
    }

    /** Folder for a relative target path inside a site, created when needed. */
    public function resolveTargetFolder(Site $site, string $relative): string
    {
        $relative = trim(dirname(trim($relative, '/')), '/');

        if ($relative === '.') {
            $relative = '';
        }

        if ($relative !== '' && preg_match('#(^|/)\.\.(/|$)#', $relative)) {
            throw new HttpException(422, 'Use a path inside this site without "..".');
        }

        if ($relative !== '') {
            foreach (explode('/', $relative) as $segment) {
                if ($segment === '' || $segment === '.' || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $segment)) {
                    throw new HttpException(422, 'Invalid target folder path.');
                }
            }
        }

        $root = realpath($this->siteRoot($site)) ?: $this->siteRoot($site);
        $folder = $relative === '' ? $root : $root.'/'.$relative;

        if (file_exists($folder) && ! is_dir($folder)) {
            throw new HttpException(422, 'The target path is not a folder.');
        }

        if (! is_dir($folder) && ! @mkdir($folder, 0755, true) && ! is_dir($folder)) {
            throw new HttpException(500, 'Could not create the target folder.');
        }

        $real = realpath($folder) ?: '';
        if (! str_starts_with($real, $root) || ($real !== $root && ! str_starts_with($real, $root.'/'))) {
            throw new HttpException(422, 'The target must be inside this site.');
        }

        return $real;
    }

    /**
     * Copy one file to another site. Returns the new path.
     * An existing target is never overwritten.
     */
    public function copy(Site $source, Site $target, string $from, string $to): string
    {
        $this->assertDifferentSites($source, $target);

        $fromPath = $this->resolveFile($source, $from);
        $name = basename(trim($to, '/'));
        if ($name === '' || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/', $name)) {
            throw new HttpException(422, 'Invalid target file name.');
        }

        $folder = $this->resolveTargetFolder($target, $to);
        $destination = $folder.'/'.$name;

        if (file_exists($destination) || is_link($destination)) {
            throw new HttpException(422, 'The target file already exists.');
        }

        if (! @copy($fromPath, $destination)) {
            @unlink($destination);
            throw new HttpException(500, 'Could not copy the file.');
        }

        return $destination;
    }

    /**
     * Move one file to another site. The source is removed only after the
     * copy has been made. Returns the new path.
     */
    public function move(Site $source, Site $target, string $from, string $to): string
    {
        $destination = $this->copy($source, $target, $from, $to);

        if (! @unlink($this->resolveFile($source, $from))) {
            @unlink($destination);
            throw new HttpException(500, 'Could not finish the move. The file was kept at the source.');
        }

        return $destination;
    }

    private function assertDifferentSites(Site $source, Site $target): void
    {
        if ($source->getKey() === $target->getKey()) {
            throw new HttpException(422, 'Choose two different sites.');
        }
    }
}
