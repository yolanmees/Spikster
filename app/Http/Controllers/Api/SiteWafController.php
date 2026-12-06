<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\SiteWafService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class SiteWafController extends Controller
{
    public function __construct(protected SiteWafService $waf) {}

    /**
     * Show the request filter for a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/waf-filter",
     *     summary="Show the request filter",
     *     description="Returns the IP addresses and networks denied by nginx for one site.",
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
     *     @OA\Response(
     *         response=200,
     *         description="Request filter",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", example="site_123"),
     *             @OA\Property(property="blocked_ips", type="array",
     *
     *                 @OA\Items(type="string", example="203.0.113.7")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function show(string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('view', $site);

        return response()->json([
            'success' => true,
            'site_id' => $site->site_id,
            'blocked_ips' => $site->waf_blocked_ips ?? [],
        ]);
    }

    /**
     * Save or clear the request filter for a site.
     *
     * @OA\Put(
     *     path="/sites/{site_id}/waf-filter",
     *     summary="Save the request filter",
     *     description="Denies the given IP addresses and networks in the site vhost. An empty list clears the filter.",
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
     *             required={"ips"},
     *
     *             @OA\Property(property="ips", type="array", description="IP addresses or networks, maximum 50",
     *
     *                 @OA\Items(type="string", example="10.0.0.0/8")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Request filter saved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="blocked_ips", type="array",
     *
     *                 @OA\Items(type="string", example="10.0.0.0/8")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid IP address"),
     *     @OA\Response(response=500, description="Daemon or nginx update failed")
     * )
     */
    public function update(Request $request, string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('update', $site);

        $validated = $request->validate([
            'ips' => 'present|array|max:50',
            'ips.*' => 'string|max:64',
        ]);

        try {
            $saved = $this->waf->set($site, (array) $validated['ips']);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        if (! $saved) {
            return response()->json([
                'success' => false,
                'message' => 'Could not update the request filter. Check the daemon and nginx config.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'blocked_ips' => $site->fresh()->waf_blocked_ips ?? [],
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
