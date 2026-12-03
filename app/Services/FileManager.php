<?php

namespace App\Services;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FileManager
{
    /** All file operations are restricted to this base path. */
    protected string $allowedBase;

    public function __construct(string $allowedBase = '/home')
    {
        $this->allowedBase = rtrim($allowedBase, '/');
    }

    private const SORT_OPTIONS = ['name', 'size', 'modified', 'type'];

    public function fetchServerContents($params, $path, $queryPath, bool $showHidden = false, string $sort = 'name'): array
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
            $directoryContent->push([
                'full_path' => $directory->getPathname(),
                'folder_name' => $directory->getFilename(),
                'type' => 'folder',
                'hidden' => str_starts_with($directory->getFilename(), '.'),
            ]);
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
            ]);
        }

        $pathContents = self::sortEntries($directoryContent, $fileContents, $sort);

        return compact('pathContents', 'params', 'path', 'queryPath', 'headers');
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

        $folders = collect($directories)->values()->sort($compare)->values();
        $sortedFiles = collect($files)->values()->sort($compare)->values();

        return $folders->concat($sortedFiles)->values();
    }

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
