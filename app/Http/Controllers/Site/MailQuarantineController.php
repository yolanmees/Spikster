<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\RemoteDaemonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MailQuarantineController extends Controller
{
    public function __construct(private RemoteDaemonService $daemon) {}

    /**
     * List quarantined messages for this site's domain.
     *
     * GET /sites/{site_id}/email/quarantine
     *
     * @OA\Get(
     *     path="/sites/{site_id}/email/quarantine",
     *     tags={"Email"},
     *     summary="List quarantined messages",
     *
     *     @OA\Parameter(name="site_id", in="path", required=true),
     *     @OA\Parameter(
     *         name="filter",
     *         in="query",
     *         required=false,
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(response=200, description="Quarantined messages")
     * )
     */
    public function index(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->with('server')->firstOrFail();

        $filter = mb_substr((string) preg_replace('/[^\w@.\-]/', '', (string) $request->query('filter', '')), 0, 128);

        if (! $site->server) {
            return response()->json(['message' => 'No server linked.'], 422);
        }
        $result = $this->daemon->send($site->server, 'email.quarantine-list', [
            'domain' => $site->domain,
            'filter' => $filter,
        ]);

        $messages = json_decode((string) ($result['output'] ?? ''), true);
        if (! is_array($messages)) {
            $messages = [];
        }

        return response()->json([
            'site_id' => $site_id,
            'domain' => $site->domain,
            'filter' => $filter,
            'messages' => $messages,
            'total' => count($messages),
        ]);
    }

    /**
     * Show one quarantined message for inspection.
     *
     * GET /sites/{site_id}/email/quarantine/{id}
     *
     * @OA\Get(
     *     path="/sites/{site_id}/email/quarantine/{id}",
     *     tags={"Email"},
     *     summary="View a quarantined message",
     *
     *     @OA\Response(response=200, description="Raw message")
     * )
     */
    public function show(string $site_id, string $id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->with('server')->firstOrFail();
        $this->authorize('manageEmail', $site);

        if ($this->validateId($id) === null) {
            return response()->json(['message' => 'Invalid quarantine ID format.'], 422);
        }

        if (! $site->server) {
            return response()->json(['message' => 'No server linked.'], 422);
        }
        $result = $this->daemon->send($site->server, 'email.quarantine-view', ['id' => $id]);

        return response()->json([
            'id' => $id,
            'success' => $result['success'] ?? false,
            'message' => $result['success'] ?? false ? ($result['output'] ?? '') : ($result['error'] ?? 'Could not view the message.'),
        ]);
    }

    /**
     * Deliver a quarantined message to its recipients.
     *
     * POST /sites/{site_id}/email/quarantine/{id}/release
     *
     * @OA\Post(
     *     path="/sites/{site_id}/email/quarantine/{id}/release",
     *     tags={"Email"},
     *     summary="Release a quarantined message",
     *
     *     @OA\Response(response=200, description="Message released")
     * )
     */
    public function release(string $site_id, string $id): JsonResponse
    {
        return $this->changeState($site_id, $id, 'email.quarantine-release');
    }

    /**
     * Delete a quarantined message without delivering it.
     *
     * DELETE /sites/{site_id}/email/quarantine/{id}
     *
     * @OA\Delete(
     *     path="/sites/{site_id}/email/quarantine/{id}",
     *     tags={"Email"},
     *     summary="Delete a quarantined message",
     *
     *     @OA\Response(response=200, description="Message deleted")
     * )
     */
    public function destroy(string $site_id, string $id): JsonResponse
    {
        return $this->changeState($site_id, $id, 'email.quarantine-delete');
    }

    private function changeState(string $site_id, string $id, string $action): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->with('server')->firstOrFail();
        $this->authorize('manageEmail', $site);

        if ($this->validateId($id) === null) {
            return response()->json(['message' => 'Invalid quarantine ID format.'], 422);
        }

        if (! $site->server) {
            return response()->json(['message' => 'No server linked.'], 422);
        }
        $result = $this->daemon->send($site->server, $action, ['id' => $id]);

        return response()->json([
            'success' => $result['success'] ?? false,
            'message' => $result['success'] ?? false ? ($result['output'] ?? '') : ($result['error'] ?? 'Quarantine action failed.'),
        ]);
    }

    private function validateId(string $id): ?string
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', $id) && ! str_contains($id, '..') ? $id : null;
    }
}
