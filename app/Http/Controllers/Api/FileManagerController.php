<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FileManager;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileManagerController extends Controller
{
    public function index(FileManager $fileManager, mixed $params = null): mixed
    {
        $path = request('site-uuid');
        $queryPath = request()->getQueryString() ?? '';
        $showHidden = request()->boolean('hidden');
        $showSizes = request()->boolean('sizes');
        $showLargest = request()->boolean('largest');

        $sort = request()->string('sort')->toString();
        if (! in_array($sort, ['name', 'size', 'modified', 'type'], true)) {
            $sort = 'name';
        }

        $search = FileManager::normalizeSearch(request()->string('search')->toString());
        $searchContents = request()->boolean('content');

        $queryPath = implode('&', array_values(array_filter(
            explode('&', $queryPath),
            fn (string $part): bool => ! str_starts_with($part, 'hidden=')
                && ! str_starts_with($part, 'sizes=')
                && ! str_starts_with($part, 'largest=')
                && ! str_starts_with($part, 'sort=')
                && ! str_starts_with($part, 'search=')
                && ! str_starts_with($part, 'content=')
        )));

        $pathContents = [];
        $headers = [];

        extract($fileManager->fetchServerContents($params, $path, $queryPath, $showHidden, $sort, $search, $searchContents, $showSizes));

        $largestFiles = [];
        $largestTruncated = false;
        if ($showLargest) {
            [$largestFiles, $largestTruncated] = $fileManager->largestFiles($path.'/'.$params);
        }

        return response()->json(
            [
                'status' => true,
                'data' => compact('pathContents', 'params', 'path', 'queryPath', 'headers', 'largestFiles', 'largestTruncated'),
            ],
            200
        );
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create(): mixed
    {
        return response()->noContent();
    }

    public function store(Request $request, FileManager $fileManager): mixed
    {
        $isStored = $fileManager->storeFile(
            $request->validate([
                'content' => 'required|json',
                'data' => 'required',
            ])
        );

        if (! $isStored) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'success', 'Failed to fail file Content!',
                ],
                200
            );
        }

        return response()->json(
            [
                'status' => true,
                'message' => 'success', 'File content saved successfully!',
            ],
            200
        );
    }

    public function show(): mixed
    {
        $validated = request()->validate([
            'pathName' => 'required|string',
        ]);

        $pathName = $this->validatePath($validated['pathName']);
        $ext = Str::afterLast($pathName, '.');

        if (! in_array($ext, [
            'jpg',
            'png',
            'jpeg',
            'webm',
            'flv',
            'mp3',
            'svg',
            'WebP',
            'mkv',
            'gif',
            'amv',
            '3gp',
            'flv',
            'f4v',
            'f4p',
            'svi',
            'f4a',
            'f4b',
        ])) {
            return response()->json(
                [
                    'status' => true,
                    'data' => File::get($pathName),
                ],
                200
            );
        } else {
            return response()->json(
                [
                    'status' => false,
                    'data' => 'file is a media type and cannot be read',
                ],
                200
            );
        }
    }

    public function showMediaFile(mixed $path): mixed
    {
        try {
            return decrypt($path);
        } catch (Exception $ex) {
            abort(404);
        }
    }

    public function edit(): mixed
    {
        $validated = request()->validate([
            'pathName' => 'required|string',
        ]);

        $pathName = $this->validatePath($validated['pathName']);
        $ext = Str::afterLast($pathName, '.');

        if (! in_array($ext, ['jpg', 'png', 'jpeg', 'webm', 'flv', 'mp3', 'svg', 'WebP', 'mkv', 'gif', 'amv', '3gp', 'flv', 'f4v', 'f4p', 'svi', 'f4a', 'f4b'])) {
            return response()->json(
                [
                    'status' => true,
                    'data' => File::get($pathName),
                ],
                200
            );
        }

        return null;
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function update(Request $request, mixed $id): mixed
    {
        return response()->noContent();
    }

    public function destroy(): mixed
    {
        $validated = request()->validate([
            'pathName' => 'required|string',
        ]);

        $pathName = $this->validatePath($validated['pathName']);

        // Block deletion of site root or home directories
        if (rtrim($pathName, '/') === '/home' || realpath($pathName) === '/home') {
            return response()->json(['status' => false, 'message' => 'Cannot delete system directory'], 403);
        }

        try {
            unlink($pathName);

            return response()->json(
                [
                    'status' => true,
                    'message' => 'file deleted successfully!',
                ],
                200
            );
        } catch (Exception $ex) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'failed to  delete file!',
                ],
                200
            );
        }
    }

    public function download(): mixed
    {
        $validated = request()->validate([
            'pathName' => 'required|string',
        ]);

        $path = $this->validatePath($validated['pathName']);

        $this->guardPath($path);

        return 'download_file_object/'.encrypt($path);
    }

    public function downloadObject(mixed $id): mixed
    {
        try {
            $decrypted = decrypt($id);

            $this->guardPath($decrypted);

            response()->download($decrypted);

            return response()->json(
                [
                    'status' => true,
                    'message' => 'file downloaded successfully!',
                ],
                200
            );
        } catch (Exception $ex) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'failed to download file!',
                ],
                200
            );
        }
    }

    public function createDirectory(FileManager $fileManager): mixed
    {
        $validated = request()->validate([
            'path' => 'required',
            'new-directory-name' => 'required',
        ]);

        if (! $fileManager->createDirectory($validated)) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Failed to create Directory!',
                ],
                200
            );
        }

        return response()->json(
            [
                'status' => true,
                'message' => 'Directory created successfully',
            ],
            200
        );
    }

    public function createFile(FileManager $fileManager): mixed
    {
        $validated = request()->validate([
            'path' => 'required',
            'new-file-name' => 'required',
        ]);

        if (! $fileManager->createFile($validated)) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Failed to create File!',
                ],
                200
            );
        }

        return response()->json(
            [
                'status' => true,
                'message' => 'File created successfully',
            ],
            200
        );
    }

    public function renameFile(FileManager $fileManager): mixed
    {
        $validated = request()->validate([
            'content' => 'required|json',
            'rename-file-name' => 'required',
        ]);

        if (! $fileManager->renameFile($validated)) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Failed to rename file!',
                ],
                200
            );
        }

        return response()->json(
            [
                'status' => true,
                'message' => 'File renamed successfully',
            ],
            200
        );
    }

    public function copy(FileManager $fileManager): mixed
    {

        $validated = request()->validate([
            'content' => 'required|json',
            'copy-file-path' => 'required',
        ]);

        if (! $fileManager->copyFile($validated)) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Failed to copy file!',
                ],
                200
            );
        }

        return response()->json(
            [
                'status' => true,
                'message' => 'File copied successfully',
            ],
            200
        );
    }

    public function move(FileManager $fileManager): mixed
    {

        $validated = request()->validate([
            'content' => 'required|json',
            'move-file-path' => 'required',
        ]);

        if (! $fileManager->moveFile($validated)) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Failed to move file!',
                ],
                200
            );
        }

        return response()->json(
            [
                'status' => true,
                'message' => 'File moved successfully',
            ],
            200
        );
    }

    public function getSlashByOS(): mixed
    {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            return '\\';
        }

        return '/';
    }

    /**
     * Ensure a path stays within /home to prevent path traversal attacks.
     */
    private function guardPath(string $path): void
    {
        $real = realpath($path) ?: $path;

        if ($real === '/home' || ! str_starts_with($real, '/home/')) {
            abort(403, 'Access denied: path outside allowed directory.');
        }
    }

    /**
     * Validate and resolve file path to prevent path traversal.
     */
    private function validatePath(string $path): string
    {
        $realPath = realpath($path);

        if ($realPath === false) {
            abort(404, 'File not found');
        }

        if (! str_starts_with($realPath, '/home/')) {
            abort(403, 'Access denied: path outside allowed directories');
        }

        return $realPath;
    }
}
