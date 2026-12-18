<?php

namespace App\Http\Controllers;

use App\Services\FileManager;
use App\Services\ImageConversionService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileManagerController extends Controller
{
    /**
     * List all Server files and Directory contents.
     *
     * @OA\Get(
     *      path="/files",
     *      summary="List all files and Directory contents",
     *      tags={"FileManager"},
     *      description="List all all server contents.",
     *
     * @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=200,
     *          description="Successful request",
     *
     *           @OA\JsonContent(
     *              type="array",
     *
     *              @OA\Items(
     *
     *                @OA\Property(
     *                    property="pathContents",
     *                    description="server content(files and directory)",
     *                    type="Files and Directories",
     *                    example="index.txt"
     *                ),
     *                  @OA\Property(
     *                    property="params'",
     *                    description="current directory name(s))",
     *                    type="Directory",
     *                    example="folder"
     *                ),
     *                @OA\Property(
     *                    property="path'",
     *                    description="File manager root path)",
     *                    type="Directory",
     *                    example="folder"
     *                ),
     *                   @OA\Property(
     *                    property=" $queryPath'",
     *                    description="Specific Server location)",
     *                    type="Directory",
     *                    example="folder"
     *                ),
     *
     *               ),
     * ),
     * ),
     *
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     *
     * )
     */
    public function index(FileManager $fileManager, Request $request, mixed $params = null): mixed
    {
        $path = $request->query('site-uuid', '');
        $queryPath = $request->getQueryString() ?? '';
        $showHidden = $request->has('hidden')
            ? $request->boolean('hidden')
            : (bool) $request->session()->get('file_manager.show_hidden', false);

        $request->session()->put('file_manager.show_hidden', $showHidden);

        $showSizes = $request->has('sizes')
            ? $request->boolean('sizes')
            : (bool) $request->session()->get('file_manager.show_sizes', false);

        $request->session()->put('file_manager.show_sizes', $showSizes);

        $showLargest = $request->has('largest')
            ? $request->boolean('largest')
            : (bool) $request->session()->get('file_manager.show_largest', false);

        $request->session()->put('file_manager.show_largest', $showLargest);

        $sort = $request->string('sort')->toString();
        if (! in_array($sort, ['name', 'size', 'modified', 'type'], true)) {
            $sort = 'name';
        }

        $search = FileManager::normalizeSearch($request->string('search')->toString());
        $searchContents = $request->boolean('content');

        // The query string doubles as the folder path. Keep display choices
        // out of it so folder links stay unchanged.
        $queryPath = implode('&', array_values(array_filter(
            explode('&', $queryPath),
            fn (string $part): bool => ! str_starts_with($part, 'hidden=')
                && ! str_starts_with($part, 'sizes=')
                && ! str_starts_with($part, 'largest=')
                && ! str_starts_with($part, 'sort=')
                && ! str_starts_with($part, 'search=')
                && ! str_starts_with($part, 'content=')
        )));

        $result = $fileManager->fetchServerContents($params, $path, $queryPath, $showHidden, $sort, $search, $searchContents, $showSizes);

        $largestFiles = [];
        $largestTruncated = false;
        if ($showLargest) {
            [$largestFiles, $largestTruncated] = $fileManager->largestFiles($path.'/'.$params);
        }

        return view('file_manager.index', [
            'pathContents' => $result['pathContents'],
            'params' => $result['params'],
            'path' => $result['path'],
            'queryPath' => $result['queryPath'],
            'headers' => $result['headers'],
            'showHidden' => $showHidden,
            'showSizes' => $showSizes,
            'showLargest' => $showLargest,
            'largestFiles' => $largestFiles,
            'largestTruncated' => $largestTruncated,
            'sort' => $sort,
            'search' => $search,
            'searchContents' => $searchContents,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        return response()->noContent();
    }

    /**
     * store/save file Content
     *
     * @OA\Post(
     *      path="/files/store",
     *      summary="files and Directory contents",
     *      tags={"FileManager"},
     *      description="update or store to a server file.",
     *
     * @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=201, description="Created request"),
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     *
     * )
     */
    public function store(Request $request, FileManager $fileManager): RedirectResponse|Response
    {
        $isStored = $fileManager->storeFile(
            $request->validate([
                'content' => 'required|json',
                'data' => 'required',
            ])
        );

        if (! $isStored) {
            return redirect()->back()->with('success', 'Failed to fail file Content.');
        }

        return redirect()->back()->with('success', 'File saved Successfully');
    }

    /**
     * View specific file content.
     *
     * @OA\Post(
     *      path="/files/show",
     *      summary="view files contents",
     *      tags={"FileManager"},
     *      description="view file manager file in readonly mode.",
     *
     *      @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=200, description="Successful request"),
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     *
     * )
     */
    public function show(): mixed
    {
        $validated = request()->validate([
            'pathName' => 'required|string',
        ]);

        $pathName = realpath($validated['pathName']);

        // Restrict reads to site home directories only
        if (! $pathName || ! str_starts_with($pathName, '/home/')) {
            abort(403, 'Access denied: path outside allowed directory.');
        }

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
            return response()->json(['nonmedia' => File::get($pathName)]);
        } else {
            return 'download_file_object/'.encrypt($pathName);
        }
    }

    public function showMediaFile(string $path): RedirectResponse|Response
    {
        try {
            return decrypt($path);
        } catch (Exception $ex) {
            abort(404);
        }
    }

    /**
     * Edit View specific file content.
     *
     * @OA\Post(
     *      path="/files/edit",
     *      summary="Edit file contents",
     *      tags={"FileManager"},
     *      description="edit file manager file and update.",
     *
     *      @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=200, description="Successful request"),
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     *
     * )
     */
    public function edit(): mixed
    {
        $validated = request()->validate([
            'pathName' => 'required|string',
        ]);

        $pathName = realpath($validated['pathName']);

        // Restrict edits to site home directories only
        if (! $pathName || ! str_starts_with($pathName, '/home/')) {
            abort(403, 'Access denied: path outside allowed directory.');
        }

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
            return File::get($pathName);
        }

        return null;
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     */
    public function update(Request $request, $id): RedirectResponse|Response
    {
        return response()->noContent();
    }

    /**
     * Delete  specific file content.
     *
     * @OA\Delete(
     *      path="/files/delete",
     *      summary="Edit file contents",
     *      tags={"FileManager"},
     *      description="delete file",
     *
     *      @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=204, description="No content"),
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     *
     * )
     */
    public function destroy(Request $request): mixed
    {
        $validated = $request->validate([
            'pathName' => 'required|string',
        ]);

        $pathName = realpath($validated['pathName']);

        // Restrict deletions to site home directories only
        if (! $pathName || ! str_starts_with($pathName, '/home/')) {
            abort(403, 'Access denied: path outside allowed directory.');
        }

        // Never allow deletion of the web root itself
        if (preg_match('#^/home/[^/]+/?$#', $pathName)) {
            abort(403, 'Access denied: cannot delete site root.');
        }

        return unlink($pathName);
    }

    /**
     * Change file or folder permissions from the browser file manager.
     */
    public function permissions(Request $request, FileManager $fileManager): RedirectResponse
    {
        $validated = $request->validate([
            'pathName' => 'required|string',
            'mode' => ['required', 'string', 'regex:/^[0-7]{3}$/'],
        ]);

        if (! $fileManager->setPermissions($validated['pathName'], $validated['mode'])) {
            return redirect()->back()->with('error', 'Permissions could not be changed.');
        }

        return redirect()->back()->with('success', "Permissions set to {$validated['mode']}.");
    }

    /**
     * Upload a file into the current directory of the file manager.
     */
    public function upload(Request $request, FileManager $fileManager): RedirectResponse
    {
        $validated = $request->validate([
            'path' => 'required|string',
            'upload' => 'required|file',
        ]);

        if (! $fileManager->upload($validated['path'], $request->file('upload'))) {
            return redirect()->back()->with('error', 'File could not be uploaded.');
        }

        return redirect()->back()->with('success', 'File uploaded successfully.');
    }

    public function compress(Request $request, FileManager $fileManager): RedirectResponse
    {
        $validated = $request->validate([
            'pathName' => 'required|string',
        ]);

        $archive = $fileManager->compress($validated['pathName']);

        if ($archive === false) {
            return redirect()->back()->with('error', 'Archive could not be created.');
        }

        return redirect()->back()->with('success', 'Archive created: '.basename($archive));
    }

    public function extract(Request $request, FileManager $fileManager): RedirectResponse
    {
        $validated = $request->validate([
            'pathName' => 'required|string',
        ]);

        $folder = $fileManager->extract($validated['pathName']);

        if ($folder === false) {
            return redirect()->back()->with('error', 'Archive could not be extracted.');
        }

        return redirect()->back()->with('success', 'Archive extracted to '.basename($folder));
    }

    /** Write a WebP or AVIF copy of a selected image. */
    public function convertImage(Request $request, ImageConversionService $images): RedirectResponse
    {
        $validated = $request->validate([
            'pathName' => 'required|string',
            'format' => 'required|string|in:webp,avif',
        ]);

        $converted = $images->convert($validated['pathName'], $validated['format']);

        if ($converted === false) {
            return redirect()->back()->with('error', 'Image could not be converted. Check the file and format.');
        }

        return redirect()->back()->with('success', 'Image converted: '.basename($converted));
    }

    /**
     * Download specific file content.
     *
     * @OA\Post(
     *      path="/files/download",
     *      summary="Download file contents",
     *      tags={"FileManager"},
     *      description="download file",
     *
     *      @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=200, description="Successful content"),
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     *
     * )
     */
    public function download(): string
    {
        $validated = request()->validate([
            'pathName' => 'required|string',
        ]);

        $path = $validated['pathName'];

        return 'download_file_object/'.encrypt($path);
    }

    public function downloadObject(string $id): mixed
    {
        try {
            return response()->download(decrypt($id));
        } catch (Exception $ex) {
            abort(404);
        }
    }

    /**
     * Create a directory on the Server
     *
     * @OA\Post(
     *      path="/files/create-directory",
     *      summary="create a new folder",
     *      tags={"FileManager"},
     *      description="create a new folder",
     *
     *      @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=200, description="Successful content"),
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     *
     * )
     */
    public function createDirectory(FileManager $fileManager): RedirectResponse
    {
        $validated = request()->validate([
            'path' => 'required',
            'new-directory-name' => 'required',
        ]);

        if (! $fileManager->createDirectory($validated)) {
            return redirect()->back()->with('success', 'Failed to create Directory!');
        }

        return redirect()->back()->with('success', 'Directory created successfully');
    }

    /**
     * Create a file on the Server
     *
     * @OA\Post(
     *      path="/files/create-file",
     *      summary="create a new file",
     *      tags={"FileManager"},
     *      description="create a new file",
     *
     *      @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=201, description="Created content"),
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     * )
     */
    public function createFile(FileManager $fileManager): RedirectResponse
    {
        $validated = request()->validate([
            'path' => 'required',
            'new-file-name' => 'required',
        ]);

        if (! $fileManager->createFile($validated)) {
            return redirect()->back()->with('success', 'Failed to create File');
        }

        return redirect()->back()->with('success', 'File created successfully');
    }

    /**
     * Rename a file on the Server
     *
     * @OA\Post(
     *      path="/files/rename-file",
     *      summary="Rename a new file",
     *      tags={"FileManager"},
     *      description="Rename a file",
     *
     *      @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=201, description="Created content"),
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     *
     * )
     */
    public function renameFile(FileManager $fileManager): RedirectResponse
    {
        $validated = request()->validate([
            'content' => 'required|json',
            'rename-file-name' => 'required',
        ]);

        if (! $fileManager->renameFile($validated)) {
            return redirect()->back()->with('success', 'Failed to rename file ');
        }

        return redirect()->back()->with('success', 'File renamed Successfully');
    }

    /**
     * Copy a file in the Server
     *
     * @OA\Post(
     *      path="/files/copy-file",
     *      summary="copy a file to the same or different directory on the server",
     *      tags={"FileManager"},
     *      description="copy a file to the same or different directory on the server",
     *
     *      @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=201, description="Created content"),
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     *
     * )
     */
    public function copy(FileManager $fileManager): RedirectResponse
    {
        $validated = request()->validate([
            'content' => 'required|json',
            'copy-file-path' => 'required',
        ]);

        if (! $fileManager->copyFile($validated)) {
            return redirect()->back()->with('success', 'Failed to copy File copied');
        }

        return redirect()->back()->with('success', 'File copied successfully');
    }

    /**
     * Move a file from one directory to another the Server
     *
     * @OA\Post(
     *      path="/files/move-file",
     *      summary="Move a file to a specific location on the server",
     *      tags={"FileManager"},
     *      description="create a new file",
     *
     *      @OA\Parameter(in="header", required=false, name="application_id", @OA\Schema(type="integer")),
     *      @OA\Parameter(in="query", required=false, name="site-uuid", @OA\Schema(type="string")),
     *
     *      @OA\Response(response=201, description="Created content"),
     *      @OA\Response(response=422, description="Invalid payload"),
     *      @OA\Response(response=401, description="Unauthorized")
     *
     * )
     */
    public function move(FileManager $fileManager): RedirectResponse
    {
        $validated = request()->validate([
            'content' => 'required|json',
            'move-file-path' => 'required',
        ]);

        if (! $fileManager->moveFile($validated)) {
            return redirect()->back()->with('success', 'failed to move file successfully');
        }

        return redirect()->back()->with('success', 'File moved successfully');
    }

    public function getSlashByOS(): string
    {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            return '\\';
        }

        return '/';
    }
}
