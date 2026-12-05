<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SitePushWebhook;
use App\Services\GitHubPushWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GitHubPushWebhookController extends Controller
{
    public function __construct(protected GitHubPushWebhookService $pushes) {}

    /**
     * Queue a release after a GitHub push.
     *
     * @OA\Post(
     *     path="/webhooks/github/push/{site_id}",
     *     summary="Publish on a GitHub push",
     *     description="Checks the GitHub signature and queues a release publish for the site branch. No login is needed.",
     *     tags={"Sites"},
     *     security={},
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
     *         response=202,
     *         description="Release publish queued",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="queued", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Release publish queued.")
     *         )
     *     ),
     *
     *     @OA\Response(response=200, description="Push ignored"),
     *     @OA\Response(response=401, description="Invalid signature"),
     *     @OA\Response(response=404, description="Site has no push webhook"),
     *     @OA\Response(response=422, description="Invalid push payload")
     * )
     */
    public function handle(Request $request, string $site_id): JsonResponse
    {
        $config = SitePushWebhook::with('site')->where('site_id', $site_id)->first();

        if ($config === null || $config->site === null) {
            return response()->json([
                'success' => false,
                'message' => 'Site not found.',
            ], 404);
        }

        if (! $this->pushes->verifySignature($request, $config)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid signature.',
            ], 401);
        }

        $payload = $request->json()->all();

        if ($payload === []) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid push payload.',
            ], 422);
        }

        $result = $this->pushes->handle($config->site, $config, $payload);

        return response()->json(array_merge(['success' => true], $result), $result['queued'] ? 202 : 200);
    }
}
