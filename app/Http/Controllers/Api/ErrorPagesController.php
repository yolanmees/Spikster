<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\ErrorPagesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ErrorPagesController extends Controller
{
    public function __construct(protected ErrorPagesService $errorPages) {}

    /**
     * List the custom error pages for a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/error-pages",
     *     summary="List custom error pages",
     *     description="Returns the supported status codes and the HTML pages stored for a site.",
     *     tags={"ErrorPages"},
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
     *     @OA\Response(
     *         response=200,
     *         description="Custom error pages",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", example="site_123"),
     *             @OA\Property(property="statuses", type="array", @OA\Items(type="integer"), example={403,404,500,502,503,504}),
     *             @OA\Property(property="pages", type="object", example={"404": "<h1>Missing</h1>"})
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function index(string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('site.view');

        return response()->json([
            'success' => true,
            'site_id' => $site->site_id,
            'statuses' => ErrorPagesService::STATUSES,
            'pages' => ErrorPagesService::pages($site),
        ]);
    }

    /**
     * Replace all custom error pages for a site. Empty values remove a page.
     *
     * @OA\Put(
     *     path="/sites/{site_id}/error-pages",
     *     summary="Save custom error pages",
     *     description="Stores the HTML pages through the daemon and updates the nginx config. Supported codes are 403, 404, 500, 502, 503 and 504.",
     *     tags={"ErrorPages"},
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
     *             required={"pages"},
     *
     *             @OA\Property(
     *                 property="pages",
     *                 type="object",
     *                 description="Status code to HTML page. Use an empty string to remove a page.",
     *                 example={"403": "<h1>Denied</h1>", "404": "<h1>Missing</h1>"},
     *
     *                 @OA\AdditionalProperties(type="string")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Pages saved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Custom error pages saved."),
     *             @OA\Property(property="pages", type="object", example={"404": "<h1>Missing</h1>"})
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid pages payload"),
     *     @OA\Response(response=500, description="Daemon or nginx update failed")
     * )
     */
    public function update(Request $request, string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('site.edit');

        $validated = $request->validate([
            'pages' => 'required|array',
            'pages.*' => 'string|max:65536',
        ]);

        try {
            $pages = ErrorPagesService::normalize($validated['pages']);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        if (! $this->errorPages->save($site, $pages)) {
            return response()->json([
                'success' => false,
                'message' => 'Could not save error pages. Check the daemon and nginx config.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Custom error pages saved.',
            'pages' => ErrorPagesService::pages($site->fresh() ?? $site),
        ]);
    }

    private function findSite(string $site_id): Site
    {
        $site = Site::where('site_id', $site_id)->first();

        if (! $site) {
            throw new NotFoundHttpException('Site not found');
        }

        return $site;
    }
}
