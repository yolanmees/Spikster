<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\QueueWorkerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class QueueWorkerController extends Controller
{
    public function __construct(protected QueueWorkerService $worker) {}

    /**
     * Show the queue worker state of a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/queue-worker",
     *     summary="Show the queue worker",
     *     description="Returns the saved queue, process count and running state of a site.",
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
     *         description="Queue worker state",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", example="site_123"),
     *             @OA\Property(property="queue", type="string, null", example="default"),
     *             @OA\Property(property="processes", type="integer, null", example=2),
     *             @OA\Property(property="running", type="boolean", example=false)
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
            'queue' => $site->queue_name,
            'processes' => $site->queue_processes,
            'running' => (bool) $site->queue_status,
        ]);
    }

    /**
     * Start or stop the queue workers of a site.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/queue-worker",
     *     summary="Start or stop queue workers",
     *     description="Start writes a supervisor program that runs artisan queue:work for the chosen queue. Stop removes that program. Only a queue name and a process count are accepted.",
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
     *             required={"action"},
     *
     *             @OA\Property(property="action", type="string", enum={"start", "stop"}, example="start"),
     *             @OA\Property(property="queue", type="string", example="default"),
     *             @OA\Property(property="processes", type="integer", example=2)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Queue worker state after the action",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="queue", type="string, null", example="default"),
     *             @OA\Property(property="processes", type="integer, null", example=2),
     *             @OA\Property(property="running", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid action, queue or process count"),
     *     @OA\Response(response=500, description="Daemon call failed")
     * )
     */
    public function run(Request $request, string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('update', $site);

        $validated = $request->validate([
            'action' => 'required|string|in:start,stop',
            'queue' => 'sometimes|string|max:60',
            'processes' => 'sometimes|integer',
        ]);

        try {
            $result = $this->worker->run(
                $site,
                $validated['action'],
                $validated['queue'] ?? '',
                isset($validated['processes']) ? (int) $validated['processes'] : null
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'message' => trim($result['output']) !== '' ? $result['output'] : 'Could not run the queue worker.',
            ], 500);
        }

        $fresh = $site->fresh() ?? $site;

        return response()->json([
            'success' => true,
            'queue' => $fresh->queue_name,
            'processes' => $fresh->queue_processes,
            'running' => (bool) $fresh->queue_status,
            'output' => $result['output'],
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
