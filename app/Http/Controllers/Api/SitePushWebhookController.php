<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\SitePushWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SitePushWebhookController extends Controller
{
    /**
     * Show the push webhook state of a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/push-webhook",
     *     summary="Show a site push webhook",
     *     description="Shows the webhook URL, branch and last push. The secret is never shown here.",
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
     *         description="Push webhook state",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="enabled", type="boolean", example=true),
     *             @OA\Property(property="branch", type="string", example="main"),
     *             @OA\Property(property="url", type="string", nullable=true),
     *             @OA\Property(property="last_push_at", type="string", nullable=true)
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

        $config = $site->pushWebhook;

        return response()->json([
            'success' => true,
            'enabled' => $config !== null && $config->is_active,
            'branch' => $config !== null ? $config->branch : ($site->branch ?? 'main'),
            'url' => $config !== null ? $this->url($site) : null,
            'last_push_at' => $config?->last_push_at?->diffForHumans(),
        ]);
    }

    /**
     * Enable push publishing for a site.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/push-webhook",
     *     summary="Enable push publishing",
     *     description="Creates a secret and a GitHub push URL for one site. Store the returned secret in GitHub.",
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
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="branch", type="string", example="main")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Push webhook created",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="url", type="string"),
     *             @OA\Property(property="secret", type="string"),
     *             @OA\Property(property="branch", type="string", example="main")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid branch")
     * )
     */
    public function store(Request $request, string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('update', $site);

        $validated = $request->validate([
            'branch' => 'sometimes|string|max:255|regex:/^[a-zA-Z0-9\/_.-]+$/',
        ]);

        $branch = $validated['branch'] ?? $site->branch ?? 'main';
        $secret = Str::random(40);

        SitePushWebhook::updateOrCreate(
            ['site_id' => $site->site_id],
            [
                'secret' => $secret,
                'branch' => $branch,
                'is_active' => true,
                'last_commit' => null,
                'last_push_at' => null,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Push webhook enabled.',
            'url' => $this->url($site),
            'secret' => $secret,
            'branch' => $branch,
        ], 201);
    }

    /**
     * Change the branch or secret of a push webhook.
     *
     * @OA\Patch(
     *     path="/sites/{site_id}/push-webhook",
     *     summary="Update a site push webhook",
     *     description="Changes the watched branch, turns publishing on or off, or rotates the secret.",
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
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="branch", type="string", example="main"),
     *             @OA\Property(property="is_active", type="boolean", example=true),
     *             @OA\Property(property="rotate_secret", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Push webhook updated",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="secret", type="string", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Push webhook not found"),
     *     @OA\Response(response=422, description="Invalid input")
     * )
     */
    public function update(Request $request, string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('update', $site);

        $validated = $request->validate([
            'branch' => 'sometimes|string|max:255|regex:/^[a-zA-Z0-9\/_.-]+$/',
            'is_active' => 'sometimes|boolean',
            'rotate_secret' => 'sometimes|boolean',
        ]);

        $config = $site->pushWebhook;

        if ($config === null) {
            abort(404, 'Push webhook not found');
        }

        $changes = [];
        $secret = null;

        if (array_key_exists('branch', $validated)) {
            $changes['branch'] = $validated['branch'];
        }

        if (array_key_exists('is_active', $validated)) {
            $changes['is_active'] = (bool) $validated['is_active'];
        }

        if (! empty($validated['rotate_secret'])) {
            $secret = Str::random(40);
            $changes['secret'] = $secret;
        }

        if ($changes !== []) {
            $config->update($changes);
        }

        return response()->json([
            'success' => true,
            'message' => 'Push webhook updated.',
            'secret' => $secret,
        ]);
    }

    /**
     * Stop publishing this site on a push.
     *
     * @OA\Delete(
     *     path="/sites/{site_id}/push-webhook",
     *     summary="Remove a site push webhook",
     *     description="Removes the secret and stops automatic publishes for the site.",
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
     *         description="Push webhook removed",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function destroy(string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('update', $site);

        $site->pushWebhook?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Push webhook removed.',
        ]);
    }

    private function findSite(string $site_id): Site
    {
        $site = Site::where('site_id', $site_id)->first();

        if ($site === null) {
            abort(404, 'Site not found');
        }

        return $site;
    }

    private function url(Site $site): string
    {
        return url('/api/webhooks/github/push/'.$site->site_id);
    }
}
