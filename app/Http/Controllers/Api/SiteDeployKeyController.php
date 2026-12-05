<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\DeployKeyService;
use Illuminate\Http\JsonResponse;

class SiteDeployKeyController extends Controller
{
    public function __construct(protected DeployKeyService $keys) {}

    /**
     * Show the deploy key of a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/deploy-key",
     *     summary="Show a site deploy key",
     *     description="Returns the public key and fingerprint. The private key stays on the server.",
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
     *         description="Deploy key state",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="public_key", type="string, null", example="ssh-ed25519 AAAAC3Nza..."),
     *             @OA\Property(property="fingerprint", type="string, null", example="N2Fk...")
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
            'public_key' => $site->deployKey?->public_key,
            'fingerprint' => $site->deployKey?->fingerprint,
        ]);
    }

    /**
     * Create a deploy key for a site.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/deploy-key",
     *     summary="Create a site deploy key",
     *     description="Creates an ed25519 key on the site server and stores its public key. An existing key is returned unchanged.",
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
     *         description="Deploy key created or already present",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Deploy key created."),
     *             @OA\Property(property="public_key", type="string", example="ssh-ed25519 AAAAC3Nza...")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=500, description="Daemon call failed")
     * )
     */
    public function store(string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('update', $site);

        $result = $this->keys->generate($site);

        return response()->json($result, $result['success'] ? 200 : 500);
    }

    /**
     * Remove the deploy key of a site.
     *
     * @OA\Delete(
     *     path="/sites/{site_id}/deploy-key",
     *     summary="Remove a site deploy key",
     *     description="Removes the key from the server and from the panel. Git deploys then stop using this key.",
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
     *         description="Deploy key removed",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Deploy key removed.")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=500, description="Daemon call failed")
     * )
     */
    public function destroy(string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('update', $site);

        $result = $this->keys->remove($site);

        return response()->json($result, $result['success'] ? 200 : 500);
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
