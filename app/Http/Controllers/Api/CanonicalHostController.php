<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\CanonicalHostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class CanonicalHostController extends Controller
{
    public function __construct(protected CanonicalHostService $canonicalHost) {}

    /**
     * Show the preferred domain for a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/preferred-domain",
     *     summary="Show the preferred domain",
     *     description="Returns the www preference of a site. Null means no host redirect is active.",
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
     *         description="Preferred domain",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", example="site_123"),
     *             @OA\Property(property="mode", type="string, null", enum={"www", "bare"}, example="www"),
     *             @OA\Property(property="host", type="string, null", example="www.example.com")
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

        $mode = $site->canonical_mode;

        return response()->json([
            'success' => true,
            'site_id' => $site->site_id,
            'mode' => $mode,
            'host' => CanonicalHostService::hostFor($site, $mode),
        ]);
    }

    /**
     * Save or reset the preferred domain for a site.
     *
     * @OA\Put(
     *     path="/sites/{site_id}/preferred-domain",
     *     summary="Save the preferred domain",
     *     description="Sets www, bare or no preference. The other www form redirects to the chosen host. Aliases keep working.",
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
     *             required={"mode"},
     *
     *             @OA\Property(property="mode", type="string, null", enum={"www", "bare"}, description="Use null to reset", example="www")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Preferred domain saved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="mode", type="string, null", example="www"),
     *             @OA\Property(property="host", type="string, null", example="www.example.com")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid mode"),
     *     @OA\Response(response=500, description="Daemon or nginx update failed")
     * )
     */
    public function update(Request $request, string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('update', $site);

        $validated = $request->validate([
            'mode' => 'nullable|string|in:www,bare',
        ]);

        $mode = array_key_exists('mode', $validated) ? $validated['mode'] : null;

        try {
            $saved = $this->canonicalHost->set($site, $mode);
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
                'message' => 'Could not save the preferred domain. Check the daemon and nginx config.',
            ], 500);
        }

        $fresh = $site->fresh() ?? $site;

        return response()->json([
            'success' => true,
            'mode' => $fresh->canonical_mode,
            'host' => CanonicalHostService::hostFor($fresh, $fresh->canonical_mode),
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
