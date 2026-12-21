<?php

namespace App\Services;

use Carbon\Carbon;
use Exception;
use FilesystemIterator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\Exception\HttpException;
use UnexpectedValueException;
use ZipArchive;

class FileManager
{
    /** All file operations are restricted to this base path. */
    protected string $allowedBase;

    public function __construct(string $allowedBase = '/home')
    {
        $this->allowedBase = rtrim($allowedBase, '/');
    }

    private const SORT_OPTIONS = ['name', 'size', 'modified', 'type'];

    /** Maximum length of a file name search term. */
    public const MAX_SEARCH_LENGTH = 100;

    /** Only read the first MB of a file when searching its contents. */
    public const MAX_CONTENT_SEARCH_BYTES = 1048576;

    /** Stop scanning a folder after this many files so a listing stays fast. */
    public const MAX_FOLDER_SIZE_FILES = 25000;

    /** Number of biggest files shown in the largest files panel. */
    public const MAX_LARGEST_FILES = 10;

    /** @return array<string, mixed> */
    public function fetchServerContents(string $params, string $path, string $queryPath, bool $showHidden = false, string $sort = 'name', string $search = '', bool $searchContents = false, bool $showSizes = false): array
    {
        $headers = explode('/', Str::after($queryPath, '/'));

        if (in_array($queryPath, $headers)) {
            array_shift($headers);
        }

        $fullPath = $path.'/'.$params;

        // Ensure we stay within /home
        $this->guardPath($fullPath);

        $directories = Finder::create()
            ->directories()
            ->ignoreDotFiles(! $showHidden)
            ->depth('< 1')
            ->in($fullPath);
        $files = Finder::create()
            ->files()
            ->ignoreDotFiles(! $showHidden)
            ->depth('< 1')
            ->in($fullPath);

        $directoryContent = collect();
        foreach ($directories as $directory) {
            $folder = [
                'full_path' => $directory->getPathname(),
                'folder_name' => $directory->getFilename(),
                'type' => 'folder',
                'hidden' => str_starts_with($directory->getFilename(), '.'),
                'permissions' => self::permissionsFor($directory->getPathname()),
            ];

            if ($showSizes) {
                [$folder['size'], $folder['size_truncated']] = self::folderSize($directory->getPathname());
            }

            $directoryContent->push($folder);
        }

        $fileContents = collect();
        foreach ($files as $file) {
            $fileContents->push([
                'filename' => $file->getFilename(),
                'size' => (int) $file->getSize(),
                'pathName' => (string) $file->getPathname(),
                'last_modified' => Carbon::parse((int) $file->getMTime())->format('M d, Y , H:i:s'),
                'type' => 'file',
                'hidden' => str_starts_with($file->getFilename(), '.'),
                'mtime' => (int) $file->getMTime(),
                'permissions' => self::permissionsFor($file->getPathname()),
            ]);
        }

        $search = self::normalizeSearch($search);
        if ($search !== '') {
            $needle = strtolower($search);
            $matches = fn (array $item): bool => str_contains(
                strtolower((string) ($item['filename'] ?? $item['folder_name'] ?? '')),
                $needle
            );
            $directoryContent = $directoryContent->filter($matches);
            if ($searchContents) {
                $fileContents = $fileContents->filter(
                    fn (array $item): bool => $matches($item)
                        || self::fileContainsText((string) $item['pathName'], $needle)
                );
            } else {
                $fileContents = $fileContents->filter($matches);
            }
        }

        $pathContents = self::sortEntries($directoryContent, $fileContents, $sort);

        return compact('pathContents', 'params', 'path', 'queryPath', 'headers');
    }

    /**
     * Three digit octal mode for display in the file list.
     */
    public static function permissionsFor(string $path): string
    {
        $mode = @fileperms($path);

        if ($mode === false) {
            return '';
        }

        return substr(sprintf('%04o', $mode & 0777), -3);
    }

    /**
     * Change the mode of a file or folder inside the allowed base path.
     * The site root itself is off limits so a typo cannot break the vhost.
     */
    public function setPermissions(string $path, string $mode): bool
    {
        if (! preg_match('/^[0-7]{3}$/', $mode)) {
            return false;
        }

        $this->guardPath($path);

        $real = realpath($path) ?: $path;

        if (preg_match('#^'.preg_quote($this->allowedBase, '#').'/[^/]+/?$#', $real)) {
            return false;
        }

        return @chmod($real, (int) octdec($mode));
    }

    /**
     * Store an uploaded file inside the allowed base path. Returns true when
     * the file was saved, false when the target is invalid or the save fails.
     */
    public function upload(string $path, UploadedFile $file): bool
    {
        $this->guardPath($path);

        $real = realpath($path) ?: $path;

        if ($real === $this->allowedBase || ! str_starts_with($real, $this->allowedBase.'/')) {
            return false;
        }

        $name = $file->getClientOriginalName();
        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\')) {
            return false;
        }

        $destination = $real.'/'.$name;
        $this->guardPath($destination);

        try {
            $file->move($real, $name);

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Create a zip file next to the given file or folder. Returns the path
     * of the archive, or false when the source cannot be archived.
     */
    public function compress(string $path): string|false
    {
        $this->guardPath($path);

        if (! file_exists($path)) {
            return false;
        }

        $real = realpath($path) ?: $path;
        $parent = dirname($real);
        $name = basename($real);

        if (preg_match('#^'.preg_quote($this->allowedBase, '#').'/[^/]+/?$#', $real)) {
            return false;
        }

        $archive = $parent.'/'.$name.'.zip';

        if (file_exists($archive)) {
            return false;
        }

        $zip = new ZipArchive;

        if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            return false;
        }

        try {
            if (is_dir($real)) {
                $this->addFolderToZip($zip, $real, $name);
            } elseif (! $zip->addFile($real, $name)) {
                $zip->close();
                @unlink($archive);

                return false;
            }
        } catch (Exception $e) {
            $zip->close();
            @unlink($archive);

            return false;
        }

        if (! $zip->close()) {
            @unlink($archive);

            return false;
        }

        return $archive;
    }

    /** Recursively add a folder and its contents with relative entry names. */
    protected function addFolderToZip(ZipArchive $zip, string $folder, string $prefix): void
    {
        if (! $zip->addEmptyDir($prefix)) {
            throw new Exception('Could not add folder to archive.');
        }

        foreach (scandir($folder) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $full = $folder.'/'.$entry;
            $relative = $prefix.'/'.$entry;

            if (is_dir($full)) {
                $this->addFolderToZip($zip, $full, $relative);
            } elseif (! $zip->addFile($full, $relative)) {
                throw new Exception('Could not add file to archive.');
            }
        }
    }

    /**
     * Extract a zip file into a new folder next to it. Returns the folder
     * path, or false when the archive cannot be read safely.
     */
    public function extract(string $path): string|false
    {
        $this->guardPath($path);

        if (! is_file($path) || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'zip') {
            return false;
        }

        $real = realpath($path) ?: $path;
        $parent = dirname($real);
        $name = pathinfo($real, PATHINFO_FILENAME);

        if (preg_match('#^'.preg_quote($this->allowedBase, '#').'/[^/]+/?$#', $real)) {
            return false;
        }

        $target = $parent.'/'.$name.'-extracted';

        if (file_exists($target)) {
            return false;
        }

        $zip = new ZipArchive;

        if ($zip->open($real) !== true) {
            return false;
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->getNameIndex($i);

                if ($entry === false || ! self::safeArchiveEntry($entry)) {
                    $zip->close();

                    return false;
                }
            }

            if (! mkdir($target, 0777, true) || ! $zip->extractTo($target)) {
                $zip->close();
                File::deleteDirectory($target);

                return false;
            }
        } catch (Exception $e) {
            $zip->close();
            File::deleteDirectory($target);

            return false;
        }

        $zip->close();

        return $target;
    }

    /** Reject absolute, traversing and drive style entries in an archive. */
    public static function safeArchiveEntry(string $entry): bool
    {
        if ($entry === '' || str_contains($entry, '\\') || str_starts_with($entry, '/')) {
            return false;
        }

        if (preg_match('/^[A-Za-z]:/', $entry)) {
            return false;
        }

        // Directory entries end with a slash, which is safe and common.
        $parts = explode('/', rtrim($entry, '/'));

        return ! in_array('..', $parts, true) && ! in_array('', $parts, true);
    }

    /**
     * Sum the bytes in a folder and its subfolders. Hidden files count too,
     * because a folder size should match what is on disk. The scan stops at
     * a fixed number of files so one large folder cannot stall the page.
     *
     * @return array{0: int, 1: bool} bytes and whether the scan was capped
     */
    public static function folderSize(string $path, int $limit = self::MAX_FOLDER_SIZE_FILES): array
    {
        $size = 0;
        $count = 0;
        $truncated = false;

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $file) {
                if (! $file->isFile() || ! $file->isReadable()) {
                    continue;
                }

                $size += (int) $file->getSize();
                $count++;

                if ($count >= $limit) {
                    $truncated = true;

                    break;
                }
            }
        } catch (UnexpectedValueException $e) {
            // An unreadable subfolder stops the scan but keeps the bytes found so far.
            $truncated = true;
        }

        return [$size, $truncated];
    }

    /**
     * Find the biggest readable files in a folder and its subfolders.
     * Hidden files count too, because disk usage does not care about names.
     * The scan stops at the same limit as the folder size scan.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: bool} top files and whether the scan was capped
     */
    public function largestFiles(string $path, int $limit = self::MAX_LARGEST_FILES, int $scanLimit = self::MAX_FOLDER_SIZE_FILES): array
    {
        $this->guardPath($path);

        $files = [];
        $count = 0;
        $truncated = false;

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $file) {
                if (! $file->isFile() || ! $file->isReadable()) {
                    continue;
                }

                $files[] = [
                    'filename' => $file->getFilename(),
                    'size' => (int) $file->getSize(),
                    'pathName' => (string) $file->getPathname(),
                ];
                $count++;

                if ($count >= $scanLimit) {
                    $truncated = true;

                    break;
                }
            }
        } catch (UnexpectedValueException $e) {
            // An unreadable subfolder stops the scan but keeps the files found so far.
            $truncated = true;
        }

        usort($files, fn (array $a, array $b): int => ($b['size'] <=> $a['size']) ?: strcasecmp($a['filename'], $b['filename']));

        return [array_slice($files, 0, max(0, $limit)), $truncated];
    }

    /** Show a byte count in the same unit as the file size column. */
    public static function formatSize(int $bytes, bool $truncated = false): string
    {
        return ($truncated ? '~' : '').number_format($bytes / 1000).' KB';
    }

    /**
     * Keep the search term short and free of characters that would break
     * folder links when the term is carried in the query string.
     */
    public static function normalizeSearch(string $search): string
    {
        $search = trim($search);

        if (strlen($search) > self::MAX_SEARCH_LENGTH) {
            $search = substr($search, 0, self::MAX_SEARCH_LENGTH);
        }

        return $search;
    }

    /**
     * Search the readable text prefix of a file. Binary files and files
     * larger than the read limit are skipped so a search cannot stall the
     * request on a large upload or database dump.
     */
    public static function fileContainsText(string $path, string $needle): bool
    {
        if ($needle === '' || ! is_file($path) || ! is_readable($path)) {
            return false;
        }

        $size = @filesize($path);
        if ($size === false || $size > self::MAX_CONTENT_SEARCH_BYTES) {
            return false;
        }

        $content = @file_get_contents($path, false, null, 0, self::MAX_CONTENT_SEARCH_BYTES);
        if ($content === false || $content === '' || str_contains($content, "\0")) {
            return false;
        }

        return str_contains(strtolower($content), $needle);
    }

    /**
     * Sort folders first, then files, using one of the supported keys.
     * Unknown keys fall back to the name.
     *
     * @param  mixed  $directories
     * @param  mixed  $files
     * @return mixed
     */
    public static function sortEntries($directories, $files, string $sort = 'name')
    {
        $sort = in_array($sort, self::SORT_OPTIONS, true) ? $sort : 'name';

        $name = fn (array $item): string => strtolower((string) ($item['filename'] ?? $item['folder_name'] ?? ''));
        $size = fn (array $item): int => (int) ($item['size'] ?? 0);
        $time = fn (array $item): int => (int) ($item['mtime'] ?? 0);
        $extension = fn (array $item): string => strtolower(pathinfo($name($item), PATHINFO_EXTENSION));

        $compare = function (array $a, array $b) use ($sort, $name, $size, $time, $extension): int {
            return match ($sort) {
                'size' => ($size($b) <=> $size($a)) ?: strcasecmp($name($a), $name($b)),
                'modified' => ($time($b) <=> $time($a)) ?: strcasecmp($name($a), $name($b)),
                'type' => ([$extension($a), $name($a)] <=> [$extension($b), $name($b)]) ?: strcasecmp($name($a), $name($b)),
                default => strcasecmp($name($a), $name($b)),
            };
        };

        /** @var Collection<int, mixed> $folders */
        /** @phpstan-ignore-next-line */
        $folders = collect($directories)->values()->sort($compare)->values();
        /** @var Collection<int, mixed> $sortedFiles */
        /** @phpstan-ignore-next-line */
        $sortedFiles = collect($files)->values()->sort($compare)->values();

        return $folders->concat($sortedFiles)->values();
    }

    /** @param array<string, mixed> $validatedFileData */
    public function storeFile(array $validatedFileData): bool
    {
        $content = json_decode($validatedFileData['content'], true);
        $pathName = $content['pathName'];
        $data = $validatedFileData['data'];

        $this->guardPath($pathName);

        try {
            return (bool) File::put($pathName, $data);
        } catch (Exception $e) {
            return false;
        }
    }

    /** @param array<string, mixed> $validatedFileData */
    public function createDirectory(array $validatedFileData): bool
    {
        $path = $validatedFileData['path'];
        $directoryName = $validatedFileData['new-directory-name'];
        $full = $path.'/'.$directoryName;

        $this->guardPath($full);

        try {
            mkdir($full);

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /** @param array<string, mixed> $validatedFileData */
    public function createFile(array $validatedFileData): bool
    {
        $path = $validatedFileData['path'];
        $fileName = $validatedFileData['new-file-name'];
        $full = $path.'/'.$fileName;

        $this->guardPath($full);

        try {
            fopen($full, 'w');

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /** @param array<string, mixed> $validatedFileData */
    public function renameFile(array $validatedFileData): bool
    {
        $fullPath = json_decode($validatedFileData['content'])->pathName;
        $path = Str::beforeLast($fullPath, '/');
        $newName = $validatedFileData['rename-file-name'];
        $newPath = $path.'/'.$newName;

        $this->guardPath($fullPath);
        $this->guardPath($newPath);

        try {
            rename($fullPath, $newPath);

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /** @param array<string, mixed> $validatedFileData */
    public function copyFile(array $validatedFileData): bool
    {
        $decodedData = json_decode($validatedFileData['content']);
        $fullPath = $decodedData->pathName;
        $fileName = $decodedData->filename;
        $ext = Str::afterLast($fileName, '.');
        $copyPath = $validatedFileData['copy-file-path'];
        $copyFull = $copyPath.'/'.$fileName;

        $this->guardPath($fullPath);
        $this->guardPath($copyPath);

        try {
            $dest = ($fullPath === $copyFull)
                ? $copyPath.'/'.Str::beforeLast($fileName, '.').'-1.'.$ext
                : $copyFull;

            copy($fullPath, $dest);

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /** @param array<string, mixed> $validatedFileData */
    public function moveFile(array $validatedFileData): bool
    {
        $decodedData = json_decode($validatedFileData['content']);
        $fullPath = $decodedData->pathName;
        $fileName = $decodedData->filename;
        $movePath = $validatedFileData['move-file-path'];

        $this->guardPath($fullPath);
        $this->guardPath($movePath);

        if ($fullPath === $movePath) {
            return false;
        }

        try {
            rename($fullPath, $movePath.'/'.$fileName);

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Ensure a path stays within /home to prevent path traversal attacks.
     *
     * @throws HttpException
     */
    protected function guardPath(string $path): void
    {
        // Resolve symlinks and .. segments where possible
        $real = realpath($path) ?: $path;

        if (! str_starts_with($real, $this->allowedBase.'/')) {
            abort(403, 'Access denied: path outside allowed directory.');
        }
    }
}
