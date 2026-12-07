<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\SiteFileTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SiteFileTransferController extends Controller
{
    public function __construct(protected SiteFileTransferService $transfer) {}

    /**
     * Copy one file from a site to another site.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/files/copy-to-site",
     *     summary="Copy a file to another site",
     *     description="Copies one small file from this site web folder to another site web folder. The user needs the manageFiles right on both sites. The target file must not exist.",
     *     tags={"Sites"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *         description="Source site identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"target_site_id", "source_path", "target_path"},
     *
     *             @OA\Property(property="target_site_id", type="string", example="site_target123"),
     *             @OA\Property(property="source_path", type="string", example="public/photo.png"),
     *             @OA\Property(property="target_path", type="string", example="public/photo.png")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="File copied",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="File copied to the target site."),
     *             @OA\Property(property="path", type="string", example="/home/web/web/public/photo.png")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid path or target file exists")
     * )
     */
    public function copy(string $site_id, Request $request): JsonResponse
    {
        return $this->transferFile($site_id, $request, false);
    }

    /**
     * Move one file from a site to another site.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/files/move-to-site",
     *     summary="Move a file to another site",
     *     description="Moves one small file from this site web folder to another site web folder. The user needs the manageFiles right on both sites. The source is removed only after the copy succeeds.",
     *     tags={"Sites"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *         description="Source site identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"target_site_id", "source_path", "target_path"},
     *
     *             @OA\Property(property="target_site_id", type="string", example="site_target123"),
     *             @OA\Property(property="source_path", type="string", example="public/photo.png"),
     *             @OA\Property(property="target_path", type="string", example="public/photo.png")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="File moved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="File moved to the target site."),
     *             @OA\Property(property="path", type="string", example="/home/web/web/public/photo.png")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid path or target file exists")
     * )
     */
    public function move(string $site_id, Request $request): JsonResponse
    {
        return $this->transferFile($site_id, $request, true);
    }

    private function transferFile(string $site_id, Request $request, bool $move): JsonResponse
    {
        $source = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageFiles', $source);

        $data = $request->validate([
            'target_site_id' => 'required|string',
            'source_path' => 'required|string',
            'target_path' => 'required|string',
        ]);

        $target = Site::where('site_id', $data['target_site_id'])->firstOrFail();
        $this->authorize('manageFiles', $target);

        try {
            $path = $move
                ? $this->transfer->move($source, $target, $data['source_path'], $data['target_path'])
                : $this->transfer->copy($source, $target, $data['source_path'], $data['target_path']);
        } catch (HttpException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->getStatusCode());
        } catch (\Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => $move ? 'Could not move the file.' : 'Could not copy the file.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => $move ? 'File moved to the target site.' : 'File copied to the target site.',
            'path' => $path,
        ]);
    }
}
