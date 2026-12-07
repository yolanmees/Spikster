<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\EmailRateLimitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class MailRateLimitController extends Controller
{
    public function __construct(private EmailRateLimitService $limits) {}

    /**
     * List outbound rate limits for a site.
     *
     * GET /sites/{site_id}/email/rate-limits
     *
     * @OA\Get(
     *     path="/sites/{site_id}/email/rate-limits",
     *     tags={"Email"},
     *     summary="List outbound rate limits",
     *
     *     @OA\Response(response=200, description="Rate limits")
     * )
     */
    public function index(string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        return response()->json([
            'site_id' => $site_id,
            'rules' => $this->limits->statusForSite($site),
        ]);
    }

    /**
     * Create or update a mailbox or domain limit.
     *
     * POST /sites/{site_id}/email/rate-limits
     *
     * @OA\Post(
     *     path="/sites/{site_id}/email/rate-limits",
     *     tags={"Email"},
     *     summary="Save an outbound rate limit",
     *
     *     @OA\Response(response=201, description="Rate limit saved")
     * )
     */
    public function store(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        $data = $request->validate([
            'scope' => 'required|in:mailbox,domain',
            'target' => 'required|string|max:255',
            'hourly_limit' => 'nullable|integer|min:1|max:1000000',
            'daily_limit' => 'nullable|integer|min:1|max:1000000',
            'warn_percent' => 'sometimes|integer|min:1|max:100',
            'enabled' => 'sometimes|boolean',
        ]);

        try {
            $rule = $this->limits->save($site, $data);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['rule' => $rule], 201);
    }

    /**
     * Delete a rate limit.
     *
     * DELETE /sites/{site_id}/email/rate-limits/{id}
     *
     * @OA\Delete(
     *     path="/sites/{site_id}/email/rate-limits/{id}",
     *     tags={"Email"},
     *     summary="Delete an outbound rate limit",
     *
     *     @OA\Response(response=200, description="Rate limit deleted")
     * )
     */
    public function destroy(string $site_id, int $id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        if (! $this->limits->remove($site, $id)) {
            return response()->json(['message' => 'Rate limit not found.'], 404);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Check a sender without counting a send.
     *
     * POST /sites/{site_id}/email/rate-limits/check
     *
     * @OA\Post(
     *     path="/sites/{site_id}/email/rate-limits/check",
     *     tags={"Email"},
     *     summary="Check a sender against outbound rate limits",
     *
     *     @OA\Response(response=200, description="Rate limit decision")
     * )
     */
    public function check(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        $sender = (string) $request->validate([
            'sender' => 'required|email|max:255',
        ])['sender'];

        return response()->json($this->limits->preview($site, $sender));
    }

    /**
     * Count one outbound send and return the updated decision.
     *
     * POST /sites/{site_id}/email/rate-limits/register
     *
     * @OA\Post(
     *     path="/sites/{site_id}/email/rate-limits/register",
     *     tags={"Email"},
     *     summary="Register an outbound send against rate limits",
     *
     *     @OA\Response(response=200, description="Send registered")
     * )
     */
    public function register(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        $sender = (string) $request->validate([
            'sender' => 'required|email|max:255',
        ])['sender'];

        $decision = $this->limits->registerSend($site, $sender);

        if (! $decision['allowed']) {
            return response()->json($decision, 429);
        }

        return response()->json($decision);
    }
}
