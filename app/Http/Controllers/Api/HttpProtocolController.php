<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\DaemonService;
use App\Services\Http2Service;
use App\Services\Http3Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class HttpProtocolController extends Controller
{
    public function __construct(
        protected Http2Service $http2,
        protected Http3Service $http3,
        protected DaemonService $daemon,
    ) {}

    /**
     * Show the HTTP protocol flags for a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/http-protocols",
     *     summary="Show the HTTP protocol flags",
     *     description="Returns the HTTP/2 and HTTP/3 flags of one site.",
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
     *         description="HTTP protocol flags",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", example="site_123"),
     *             @OA\Property(property="http2", type="boolean", example=true),
     *             @OA\Property(property="http3", type="boolean", example=false),
     *             @OA\Property(property="quic_supported", type="boolean", example=true)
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
            'http2' => (bool) $site->http2,
            'http3' => (bool) $site->http3,
            'quic_supported' => $this->daemon->nginxSupportsQuic(),
        ]);
    }

    /**
     * Save the HTTP protocol flags for a site.
     *
     * @OA\Put(
     *     path="/sites/{site_id}/http-protocols",
     *     summary="Save the HTTP protocol flags",
     *     description="Turns HTTP/2 and HTTP/3 on or off through the daemon. Give one flag or both. HTTP/3 needs nginx with QUIC support.",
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
     *
     *             @OA\Property(property="http2", type="boolean", example=true),
     *             @OA\Property(property="http3", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="HTTP protocol flags saved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="http2", type="boolean", example=true),
     *             @OA\Property(property="http3", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid flag or panel site"),
     *     @OA\Response(response=500, description="Daemon or nginx update failed")
     * )
     */
    public function update(Request $request, string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('update', $site);

        $validated = $request->validate([
            'http2' => 'required_without:http3|boolean',
            'http3' => 'required_without:http2|boolean',
        ]);

        $services = ['http2' => $this->http2, 'http3' => $this->http3];

        foreach ($services as $field => $service) {
            if (! array_key_exists($field, $validated)) {
                continue;
            }

            try {
                $saved = $service->set($site, (bool) $validated[$field]);
            } catch (RuntimeException $e) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            if (! $saved) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not update the HTTP protocol. Check the daemon and nginx config.',
                    'http2' => (bool) ($site->fresh() ?? $site)->http2,
                    'http3' => (bool) ($site->fresh() ?? $site)->http3,
                ], 500);
            }
        }

        $fresh = $site->fresh() ?? $site;

        return response()->json([
            'success' => true,
            'http2' => (bool) $fresh->http2,
            'http3' => (bool) $fresh->http3,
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
