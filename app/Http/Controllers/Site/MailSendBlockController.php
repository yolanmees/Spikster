<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\EmailSendBlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class MailSendBlockController extends Controller
{
    public function __construct(private EmailSendBlockService $blocks) {}

    /**
     * List send blocks for a site.
     *
     * GET /sites/{site_id}/email/send-blocks
     *
     * @OA\Get(
     *     path="/sites/{site_id}/email/send-blocks",
     *     tags={"Email"},
     *     summary="List blocked mailboxes",
     *
     *     @OA\Response(response=200, description="Send blocks")
     * )
     */
    public function index(string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        return response()->json([
            'site_id' => $site_id,
            'blocks' => $this->blocks->statusForSite($site),
        ]);
    }

    /**
     * Block one mailbox from sending.
     *
     * POST /sites/{site_id}/email/send-blocks
     *
     * @OA\Post(
     *     path="/sites/{site_id}/email/send-blocks",
     *     tags={"Email"},
     *     summary="Block a mailbox from sending",
     *
     *     @OA\Response(response=201, description="Mailbox blocked")
     * )
     */
    public function store(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        $data = $request->validate([
            'email' => 'required|email|max:255',
            'reason' => 'nullable|string|max:255',
            'minutes' => 'nullable|integer|min:1|max:10080',
        ]);

        try {
            $block = $this->blocks->block($site, $data);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['block' => $block], 201);
    }

    /**
     * Release a send block.
     *
     * DELETE /sites/{site_id}/email/send-blocks/{id}
     *
     * @OA\Delete(
     *     path="/sites/{site_id}/email/send-blocks/{id}",
     *     tags={"Email"},
     *     summary="Release a blocked mailbox",
     *
     *     @OA\Response(response=200, description="Mailbox released")
     * )
     */
    public function destroy(string $site_id, int $id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        if (! $this->blocks->unblock($site, $id)) {
            return response()->json(['message' => 'Send block not found.'], 404);
        }

        return response()->json(['success' => true]);
    }
}
