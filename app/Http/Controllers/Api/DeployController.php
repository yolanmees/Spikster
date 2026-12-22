<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\DeploySite;
use App\Models\Deployment;
use App\Models\Site;
use App\Services\DeploymentService;
use App\Services\PrPreviewService;
use App\Services\ZeroDowntimeReleaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeployController extends Controller
{
    public function __construct(
        protected DeploymentService $deploymentService,
        protected ZeroDowntimeReleaseService $releaseService,
        protected PrPreviewService $prPreviewService
    ) {}

    /**
     * Queue a git deployment for one site.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/deploy",
     *     summary="Queue a deployment",
     *     description="Queues a git deployment for a site with a repository. Only users with the site.deploy permission can use this call.",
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
     *         description="Deployment queued",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Deployment queued"),
     *             @OA\Property(property="deployment", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No deploy permission"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Site has no repository")
     * )
     */
    public function deploy(Request $request, string $siteId): JsonResponse
    {
        $site = $this->findSite($siteId);
        $this->authorize('deploy', $site);

        if (! $site->hasRepository()) {
            return $this->error('Site does not have a repository configured', 422);
        }

        $deployment = Deployment::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server_id,
            'status' => 'pending',
            'branch' => $site->branch,
            'triggered_by' => 'user',
            'user_id' => $request->user()?->id,
        ]);

        DeploySite::dispatch($deployment);

        return response()->json([
            'success' => true,
            'message' => 'Deployment queued',
            'deployment' => [
                'id' => $deployment->id,
                'status' => $deployment->status,
            ],
        ]);
    }

    /**
     * List the last deployments of one site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/deployments",
     *     summary="List deployments",
     *     description="Returns the last 20 deployments of a site. Only users who may view the site can use this call.",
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
     *         description="Deployment list",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="deployments", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function history(string $siteId): JsonResponse
    {
        $site = $this->findSite($siteId);
        $this->authorize('view', $site);

        $deployments = Deployment::where('site_id', $site->site_id)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get()
            ->map(fn (Deployment $d) => [
                'id' => $d->id,
                'status' => $d->status,
                'branch' => $d->branch,
                'commit_hash' => $d->commit_hash,
                'commit_message' => $d->commit_message,
                'error_message' => $d->error_message,
                'steps' => $d->steps,
                'duration' => $d->getFormattedDuration(),
                'triggered_by' => $d->triggered_by,
                'started_at' => $d->started_at?->diffForHumans(),
                'completed_at' => $d->completed_at?->diffForHumans(),
                'created_at' => $d->created_at?->diffForHumans(),
            ]);

        return response()->json([
            'success' => true,
            'deployments' => $deployments,
        ]);
    }

    /**
     * Roll back one site to an earlier successful deployment.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/deployments/{deployment}/rollback",
     *     summary="Roll back a deployment",
     *     description="Only a successful deployment of this site with a commit hash can be used. A new rollback deployment is queued.",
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
     *         name="deployment",
     *         in="path",
     *         required=true,
     *         description="Deployment identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Rollback queued",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Rollback queued"),
     *             @OA\Property(property="deployment", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No deploy permission"),
     *     @OA\Response(response=404, description="Site or deployment not found"),
     *     @OA\Response(response=422, description="Deployment cannot be rolled back")
     * )
     */
    public function rollback(Request $request, string $siteId, Deployment $deployment): JsonResponse
    {
        $site = $this->findSite($siteId);
        $this->authorize('deploy', $site);

        if ($deployment->site_id !== $site->site_id) {
            abort(404, 'Deployment not found');
        }

        if (! $deployment->isSuccessful()) {
            return $this->error('Can only rollback to a successful deployment', 422);
        }

        if (! $deployment->commit_hash) {
            return $this->error('Deployment has no commit hash to rollback to', 422);
        }

        try {
            $this->deploymentService->rollback($site, $deployment->commit_hash);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }

        $rollback = Deployment::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server_id,
            'status' => 'pending',
            'branch' => $site->branch,
            'commit_hash' => $deployment->commit_hash,
            'triggered_by' => 'user',
            'user_id' => $request->user()?->id,
        ]);

        DeploySite::dispatch($rollback);

        return response()->json([
            'success' => true,
            'message' => 'Rollback queued',
            'deployment' => [
                'id' => $rollback->id,
                'status' => $rollback->status,
            ],
        ]);
    }

    /**
     * List recent git commits of a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/git-history",
     *     summary="List git commits",
     *     description="Returns the last git commits from the site repository.",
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
     *         description="Commit list",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="commits", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function gitHistory(string $siteId): JsonResponse
    {
        $site = $this->findSite($siteId);
        $this->authorize('view', $site);

        try {
            $commits = $this->deploymentService->getDeploymentHistory($site);

            return response()->json([
                'success' => true,
                'commits' => $commits,
            ]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }

    /**
     * Activate a fresh release without downtime.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/release/activate",
     *     summary="Activate a release",
     *     description="Builds a fresh release and swaps a symlink. The old release stays live until the new one is ready. Only users with the site.deploy permission can use this call.",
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
     *         response=200,
     *         description="Release activated",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Release activated."),
     *             @OA\Property(property="release_dir", type="string")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No deploy permission"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Site has no repository or input is invalid"),
     *     @OA\Response(response=500, description="Activation failed")
     * )
     */
    public function activateRelease(Request $request, string $siteId): JsonResponse
    {
        $site = $this->findSite($siteId);
        $this->authorize('deploy', $site);

        if (! $site->hasRepository()) {
            return $this->error('Site does not have a repository configured', 422);
        }

        $validated = $request->validate([
            'branch' => 'sometimes|string|max:255|regex:/^[a-zA-Z0-9\/_.-]+$/',
        ]);

        try {
            $result = $this->releaseService->activate($site, $validated['branch'] ?? null, (string) $request->user()?->id);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        if (! $result['success']) {
            return $this->error($result['message'], 500);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'release_dir' => $result['release_dir'],
            'deployment' => [
                'id' => $result['deployment']?->id,
                'status' => $result['deployment']?->status,
            ],
        ]);
    }

    /**
     * Roll back to the previous release.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/release/rollback",
     *     summary="Roll back a release",
     *     description="Points the site at the previous release, or at a chosen release folder. The old build is kept on disk.",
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
     *             @OA\Property(property="release_dir", type="string", nullable=true, example="/home/user/releases/release-20261205-120000.000000000")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Release rolled back",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Release rolled back."),
     *             @OA\Property(property="release_dir", type="string")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No deploy permission"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid release directory"),
     *     @OA\Response(response=500, description="Rollback failed")
     * )
     */
    public function rollbackRelease(Request $request, string $siteId): JsonResponse
    {
        $site = $this->findSite($siteId);
        $this->authorize('deploy', $site);

        $validated = $request->validate([
            'release_dir' => 'sometimes|string|max:255',
        ]);

        try {
            $result = $this->releaseService->rollback(
                $site,
                $validated['release_dir'] ?? null,
                (string) $request->user()?->id
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        if (! $result['success']) {
            return $this->error($result['message'], 500);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'release_dir' => $result['release_dir'],
            'deployment' => [
                'id' => $result['deployment']?->id,
                'status' => $result['deployment']?->status,
            ],
        ]);
    }

    /**
     * Create a preview for one pull request.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/preview/pr",
     *     summary="Create a pull request preview",
     *     description="Builds the pull request branch in its own folder and serves it on a dedicated port. Only users with the site.deploy permission can use this call.",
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
     *             required={"pull_request"},
     *
     *             @OA\Property(property="pull_request", type="integer", example=42),
     *             @OA\Property(property="branch", type="string", example="feature/my-change")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Preview created",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Preview for pull request 42 ready."),
     *             @OA\Property(property="url", type="string", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No deploy permission"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid pull request or branch"),
     *     @OA\Response(response=500, description="Preview creation failed")
     * )
     */
    public function createPrPreview(Request $request, string $siteId): JsonResponse
    {
        $site = $this->findSite($siteId);
        $this->authorize('deploy', $site);

        $validated = $request->validate([
            'pull_request' => 'required|integer|min:1|max:99',
            'branch' => 'sometimes|string|max:255|regex:/^[a-zA-Z0-9\/_.-]+$/',
        ]);

        try {
            $result = $this->prPreviewService->create(
                $site,
                (int) $validated['pull_request'],
                $validated['branch'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        if (! $result['success']) {
            return $this->error($result['message'], 500);
        }

        return response()->json($result);
    }

    /**
     * Remove one pull request preview.
     *
     * @OA\Delete(
     *     path="/sites/{site_id}/preview/pr/{pull_request}",
     *     summary="Remove a pull request preview",
     *     description="Removes the vhost and build of one pull request preview. The live site is not touched.",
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
     *         name="pull_request",
     *         in="path",
     *         required=true,
     *         description="Pull request number, from 1 to 99",
     *
     *         @OA\Schema(type="integer", minimum=1, maximum=99)
     *     ),
     *
     *     @OA\Response(response=200, description="Preview removed"),
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No deploy permission"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid pull request number"),
     *     @OA\Response(response=500, description="Preview removal failed")
     * )
     */
    public function removePrPreview(string $siteId, int $pullRequest): JsonResponse
    {
        $site = $this->findSite($siteId);
        $this->authorize('deploy', $site);

        try {
            $result = $this->prPreviewService->remove($site, $pullRequest);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        if (! $result['success']) {
            return $this->error($result['message'], 500);
        }

        return response()->json($result);
    }

    private function findSite(string $siteId): Site
    {
        $site = Site::where('site_id', $siteId)->first();

        if (! $site) {
            abort(404, 'Site not found');
        }

        return $site;
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], $status);
    }
}
