<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\ConfigFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConfigFileController extends Controller
{
    public function __construct(protected ConfigFileService $files) {}

    /**
     * Read one app config file of a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/config-files/{file}",
     *     summary="Read a site config file",
     *     description="Reads .htaccess or web.config from the site document root. Only users with the manageFiles permission can use this call.",
     *     tags={"Sites"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *         description="Site identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="file",
     *         in="path",
     *         required=true,
     *         description="File name, .htaccess or web.config",
     *
     *         @OA\Schema(type="string", enum={".htaccess", "web.config"})
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="File content",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="file", type="string", example=".htaccess"),
     *             @OA\Property(property="content", type="string", example="")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid file name or file too large")
     * )
     */
    public function show(string $site_id, string $file): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('manageFiles', $site);

        try {
            $name = ConfigFileService::fileName($file);
            $content = $this->files->read($site, $name);
            $hasBackup = $this->files->hasBackup($site, $name);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'file' => $name,
            'content' => $content,
            'has_backup' => $hasBackup,
        ]);
    }

    /**
     * Replace one app config file of a site.
     *
     * @OA\Put(
     *     path="/sites/{site_id}/config-files/{file}",
     *     summary="Save a site config file",
     *     description="Replaces .htaccess or web.config in the site document root. The old file is kept as a backup. nginx does not read these files. Only users with the manageFiles permission can use this call.",
     *     tags={"Sites"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *         description="Site identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="file",
     *         in="path",
     *         required=true,
     *         description="File name, .htaccess or web.config",
     *
     *         @OA\Schema(type="string", enum={".htaccess", "web.config"})
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"content"},
     *
     *             @OA\Property(property="content", type="string", example="Options -Indexes")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="File saved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Config file saved."),
     *             @OA\Property(property="file", type="string", example=".htaccess"),
     *             @OA\Property(property="content", type="string", example="Options -Indexes")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid content or failed write")
     * )
     */
    public function update(Request $request, string $site_id, string $file): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('manageFiles', $site);

        $validated = $request->validate([
            'content' => 'nullable|string',
        ]);

        try {
            $content = (string) ($validated['content'] ?? '');
            $name = ConfigFileService::fileName($file);
            if (! $this->files->write($site, $name, $content)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not save config file. Check the site folder.',
                ], 422);
            }
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Config file saved.',
            'file' => $name,
            'content' => $content,
            'has_backup' => $this->files->hasBackup($site, $name),
        ]);
    }

    /**
     * Put the saved version of one app config file back.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/config-files/{file}/restore",
     *     summary="Restore a saved site config file",
     *     description="Puts the last saved version of .htaccess or web.config back. The version that was live becomes the new saved version. Only users with the manageFiles permission can use this call.",
     *     tags={"Sites"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *         description="Site identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="file",
     *         in="path",
     *         required=true,
     *         description="File name, .htaccess or web.config",
     *
     *         @OA\Schema(type="string", enum={".htaccess", "web.config"})
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="File restored",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Config file restored."),
     *             @OA\Property(property="file", type="string", example=".htaccess"),
     *             @OA\Property(property="content", type="string", example="Options -Indexes")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="No saved version or invalid file name")
     * )
     */
    public function restore(string $site_id, string $file): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('manageFiles', $site);

        try {
            $name = ConfigFileService::fileName($file);
            if (! $this->files->restore($site, $name)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No saved version of this config file.',
                ], 422);
            }
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Config file restored.',
            'file' => $name,
            'content' => $this->files->read($site, $name),
        ]);
    }

    private function findSite(string $site_id): Site
    {
        $site = Site::where('site_id', $site_id)->first();

        if (! $site) {
            abort(404, 'Site not found');
        }

        return $site;
    }
}
