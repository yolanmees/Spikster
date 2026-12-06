<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\ImageConversionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ImageConversionController extends Controller
{
    public function __construct(protected ImageConversionService $images) {}

    /**
     * Convert one image in a site folder to WebP or AVIF.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/files/image-convert",
     *     summary="Convert an image to WebP or AVIF",
     *     description="Writes a new image next to the source file. The source is never changed. Only users with the manageFiles right can use this call. The format must be supported by this PHP build and the target file must not exist.",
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
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"pathName", "format"},
     *
     *             @OA\Property(property="pathName", type="string", example="/home/webuser/example.com/public/photo.png"),
     *             @OA\Property(property="format", type="string", enum={"webp", "avif"}, example="webp")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Image converted",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Image converted: photo.webp"),
     *             @OA\Property(property="path", type="string", example="/home/webuser/example.com/public/photo.webp"),
     *             @OA\Property(property="format", type="string", example="webp"),
     *             @OA\Property(property="supported_formats", type="array",
     *
     *                 @OA\Items(type="string", example="webp")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid path, format or source file"),
     *     @OA\Response(response=500, description="Could not write the converted image")
     * )
     */
    public function convert(string $site_id, Request $request): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->first();

        if (! $site) {
            abort(404, 'Site not found');
        }

        $this->authorize('manageFiles', $site);

        $validated = $request->validate([
            'pathName' => 'required|string',
            'format' => 'required|string|in:webp,avif',
        ]);

        $siteRoot = $this->images->allowedBase().'/'.$site->username.'/'.$site->domain;
        $path = $validated['pathName'];

        if (! str_starts_with($path, $siteRoot.'/')) {
            return response()->json([
                'success' => false,
                'message' => 'The file must be inside this site.',
            ], 422);
        }

        try {
            $converted = $this->images->convert($path, $validated['format']);
        } catch (HttpException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->getStatusCode());
        } catch (\Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Could not write the converted image.',
            ], 500);
        }

        if ($converted === false) {
            return response()->json([
                'success' => false,
                'message' => 'Image could not be converted. Check the file and format.',
                'supported_formats' => ImageConversionService::supportedFormats(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Image converted: '.basename($converted),
            'path' => $converted,
            'format' => $validated['format'],
            'supported_formats' => ImageConversionService::supportedFormats(),
        ]);
    }
}
