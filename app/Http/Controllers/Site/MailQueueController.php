<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\RemoteDaemonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class MailQueueController extends Controller
{
    public function __construct(private RemoteDaemonService $daemon) {}

    /**
     * List messages currently in the mail queue for this site's server.
     *
     * GET /sites/{site_id}/email/queue
     *
     * @OA\Get(
     *     path="/sites/{site_id}/email/queue",
     *     tags={"Email"},
     *     summary="Search the mail queue",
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
     *     @OA\Response(response=200, description="Queue messages")
     * )
     */
    public function index(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->with('server')->firstOrFail();

        $filter = mb_substr((string) preg_replace('/[^\w@.\-]/', '', (string) $request->query('filter', '')), 0, 128);

        if (! $site->server) {
            return response()->json(['message' => 'No server linked.'], 422);
        }
        $result = $this->daemon->send($site->server, 'email.queue-list', [
            'domain' => $site->domain,
            'filter' => $filter,
        ]);

        $queue = json_decode((string) ($result['output'] ?? ''), true);
        if (! is_array($queue)) {
            $queue = [];
        }

        return response()->json([
            'site_id' => $site_id,
            'domain' => $site->domain,
            'filter' => $filter,
            'queue' => $queue,
            'total' => count($queue),
        ]);
    }

    /**
     * Hold a message so delivery pauses.
     *
     * POST /sites/{site_id}/email/queue/{queue_id}/hold
     *
     * @OA\Post(
     *     path="/sites/{site_id}/email/queue/{queue_id}/hold",
     *     tags={"Email"},
     *     summary="Hold a mail queue message",
     *
     *     @OA\Response(response=200, description="Message held")
     * )
     */
    public function hold(string $site_id, string $queue_id): JsonResponse
    {
        return $this->changeState($site_id, $queue_id, 'email.queue-hold');
    }

    /**
     * Release a held message so delivery resumes.
     *
     * POST /sites/{site_id}/email/queue/{queue_id}/release
     *
     * @OA\Post(
     *     path="/sites/{site_id}/email/queue/{queue_id}/release",
     *     tags={"Email"},
     *     summary="Release a held mail queue message",
     *
     *     @OA\Response(response=200, description="Message released")
     * )
     */
    public function release(string $site_id, string $queue_id): JsonResponse
    {
        return $this->changeState($site_id, $queue_id, 'email.queue-release');
    }

    private function changeState(string $site_id, string $queue_id, string $action): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->with('server')->firstOrFail();
        $this->authorize('manageEmail', $site);

        if (! preg_match('/^[A-F0-9]{6,32}$/i', $queue_id)) {
            return response()->json(['message' => 'Invalid queue ID format.'], 422);
        }

        if (! $site->server) {
            return response()->json(['message' => 'No server linked.'], 422);
        }
        $result = $this->daemon->send($site->server, $action, [
            'queue_id' => $queue_id,
        ]);

        return response()->json([
            'success' => $result['success'] ?? false,
            'message' => $result['success'] ?? false ? ($result['output'] ?? '') : ($result['error'] ?? 'Queue action failed.'),
        ]);
    }

    /**
     * Retry (flush) a specific message in the mail queue.
     *
     * POST /sites/{site_id}/email/queue/{queue_id}/retry
     */
    public function retry(string $site_id, string $queue_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->with('server')->firstOrFail();

        // Sanitize queue_id: postfix queue IDs are alphanumeric
        if (! preg_match('/^[A-F0-9]+$/i', $queue_id)) {
            return response()->json(['message' => 'Invalid queue ID format.'], 422);
        }

        if (! $site->server) {
            return response()->json(['message' => 'No server linked.'], 422);
        }
        $result = $this->daemon->send($site->server, 'email.queue-retry', [
            'queue_id' => $queue_id,
        ]);

        return response()->json([
            'success' => $result['success'] ?? false,
            'message' => $result['message'] ?? '',
        ]);
    }

    /**
     * Delete a specific message from the mail queue.
     *
     * DELETE /sites/{site_id}/email/queue/{queue_id}
     */
    public function destroy(string $site_id, string $queue_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->with('server')->firstOrFail();

        if (! preg_match('/^[A-F0-9]+$/i', $queue_id)) {
            return response()->json(['message' => 'Invalid queue ID format.'], 422);
        }

        if (! $site->server) {
            return response()->json(['message' => 'No server linked.'], 422);
        }
        $result = $this->daemon->send($site->server, 'email.queue-delete', [
            'queue_id' => $queue_id,
        ]);

        return response()->json([
            'success' => $result['success'] ?? false,
            'message' => $result['message'] ?? '',
        ]);
    }

    /**
     * Retrieve recent mail log lines for the site's domain.
     *
     * GET /sites/{site_id}/email/logs
     *
     * Query params:
     *   - lines (int, default 100, max 1000): number of recent log lines
     *   - filter (string, optional): substring to filter by
     */
    public function logs(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->with('server')->firstOrFail();

        $lines = min((int) ($request->query('lines', 100)), 1000);
        $filter = $request->query('filter', '');

        // Sanitize filter to prevent log-injection artefacts being echoed back
        $filter = mb_substr((string) preg_replace('/[^\w\s@.\-]/', '', (string) $filter), 0, 128);

        if (! $site->server) {
            return response()->json(['message' => 'No server linked.'], 422);
        }
        $result = $this->daemon->send($site->server, 'email.log-tail', [
            'domain' => $site->domain,
            'lines' => $lines,
            'filter' => $filter,
        ]);

        return response()->json([
            'site_id' => $site_id,
            'domain' => $site->domain,
            'lines' => $result['lines'] ?? [],
            'count' => count($result['lines'] ?? []),
        ]);
    }

    /**
     * Show the recent mail log lines for one queue message.
     *
     * GET /sites/{site_id}/email/queue/{queue_id}/trace
     *
     * @OA\Get(
     *     path="/sites/{site_id}/email/queue/{queue_id}/trace",
     *     tags={"Email"},
     *     summary="Trace one mail queue message",
     *
     *     @OA\Parameter(name="site_id", in="path", required=true),
     *     @OA\Parameter(name="queue_id", in="path", required=true),
     *
     *     @OA\Response(response=200, description="Mail log lines for the message")
     * )
     */
    public function trace(string $site_id, string $queue_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->with('server')->firstOrFail();
        $this->authorize('manageEmail', $site);

        if (! preg_match('/^[A-F0-9]{6,32}$/i', $queue_id)) {
            return response()->json(['message' => 'Invalid queue ID format.'], 422);
        }

        try {
            if (! $site->server) {
                return response()->json(['message' => 'No server linked.'], 422);
            }
            $result = $this->daemon->send($site->server, 'email.queue-trace', [
                'queue_id' => $queue_id,
            ]);
        } catch (Throwable) {
            return response()->json(['message' => 'Could not load the message trace.'], 502);
        }

        if (! ($result['success'] ?? false)) {
            return response()->json(['message' => 'Could not load the message trace.'], 502);
        }

        $lines = json_decode((string) ($result['output'] ?? ''), true);

        return response()->json([
            'site_id' => $site_id,
            'queue_id' => $queue_id,
            'lines' => is_array($lines) ? $lines : [],
            'count' => is_array($lines) ? count($lines) : 0,
        ]);
    }
}
