<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\NodeRuntimeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class NodeRuntimeController extends Controller
{
    public function __construct(protected NodeRuntimeService $runtime) {}

    /**
     * Show the Node.js runtime state of a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/node-runtime",
     *     summary="Show the Node.js runtime",
     *     description="Returns the saved start script, port and running state of a site.",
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
     *         description="Node.js runtime state",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", example="site_123"),
     *             @OA\Property(property="script", type="string, null", example="app.js"),
     *             @OA\Property(property="port", type="integer, null", example=3000),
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
            'script' => $site->node_script,
            'port' => $site->node_port,
            'running' => (bool) $site->node_status,
        ]);
    }

    /**
     * Start or stop the Node.js app of a site.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/node-runtime",
     *     summary="Start or stop a Node.js app",
     *     description="Start runs the script with PM2 on the chosen port. Stop removes the PM2 entry. Only a file name in the site root is allowed.",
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
     *             @OA\Property(property="script", type="string", example="app.js"),
     *             @OA\Property(property="port", type="integer", example=3000)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Runtime state after the action",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="script", type="string, null", example="app.js"),
     *             @OA\Property(property="port", type="integer, null", example=3000),
     *             @OA\Property(property="running", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid action, script or port"),
     *     @OA\Response(response=500, description="Daemon call failed")
     * )
     */
    public function run(Request $request, string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('update', $site);

        $validated = $request->validate([
            'action' => 'required|string|in:start,stop',
            'script' => 'sometimes|string|max:120',
            'port' => 'sometimes|integer',
        ]);

        try {
            $result = $this->runtime->run(
                $site,
                $validated['action'],
                $validated['script'] ?? '',
                isset($validated['port']) ? (int) $validated['port'] : null
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'message' => trim($result['output']) !== '' ? $result['output'] : 'Could not run the Node app.',
            ], 500);
        }

        $fresh = $site->fresh() ?? $site;

        return response()->json([
            'success' => true,
            'script' => $fresh->node_script,
            'port' => $fresh->node_port,
            'running' => (bool) $fresh->node_status,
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
