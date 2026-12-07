<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\FailoverWatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FailoverWatchController extends Controller
{
    public function __construct(protected FailoverWatchService $watch) {}

    /**
     * Show the current replica health.
     *
     * @OA\Get(
     *     path="/servers/{server_id}/failover-health",
     *     summary="Show replica health",
     *     description="Reports the state of the database replica and any lag behind the source. It only reads status, it never switches servers.",
     *     tags={"Servers"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="server_id",
     *         in="path",
     *         required=true,
     *         description="Server identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Replica health",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="server_id", type="string", example="srv_123"),
     *             @OA\Property(property="replica", type="object"),
     *             @OA\Property(property="checked_at", type="string", example="2026-12-07T16:00:00+00:00")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found")
     * )
     */
    public function health(string $serverId): JsonResponse
    {
        $server = Server::where('server_id', $serverId)->firstOrFail();
        $this->authorize('viewMetrics', $server);

        return response()->json(array_merge(
            ['success' => true, 'server_id' => $serverId],
            $this->watch->replicaHealth()
        ));
    }

    /**
     * Save a settings baseline for drift checks.
     *
     * @OA\Post(
     *     path="/servers/{server_id}/drift-baseline",
     *     summary="Save a settings baseline",
     *     description="Saves a small set of server settings to compare on the next drift check. Only users with the server configure right can use this call.",
     *     tags={"Servers"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="server_id",
     *         in="path",
     *         required=true,
     *         description="Server identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"values"},
     *
     *             @OA\Property(property="values", type="object", example={"php": "8.4", "hostname": "web01"})
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Baseline saved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="scope", type="string", example="server:srv_123"),
     *             @OA\Property(property="fields", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found"),
     *     @OA\Response(response=422, description="Invalid settings")
     * )
     */
    public function capture(Request $request, string $serverId): JsonResponse
    {
        $server = Server::where('server_id', $serverId)->firstOrFail();
        $this->authorize('manageDisks', $server);

        $validated = $request->validate([
            'values' => 'required|array|max:50',
        ]);

        $scope = 'server:'.$serverId;
        $result = $this->watch->capture($scope, $validated['values']);

        return response()->json(array_merge(['success' => true, 'scope' => $scope], $result));
    }

    /**
     * Compare settings with the saved baseline.
     *
     * @OA\Post(
     *     path="/servers/{server_id}/drift-check",
     *     summary="Check settings drift",
     *     description="Compares the given settings with the saved baseline and lists every field that changed. It only reports drift, it never changes settings.",
     *     tags={"Servers"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="server_id",
     *         in="path",
     *         required=true,
     *         description="Server identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"values"},
     *
     *             @OA\Property(property="values", type="object", example={"php": "8.4", "hostname": "web01"})
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Drift result",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="scope", type="string", example="server:srv_123"),
     *             @OA\Property(property="baseline_found", type="boolean", example=true),
     *             @OA\Property(property="changed", type="boolean", example=false),
     *             @OA\Property(property="changes", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="checked_at", type="string", example="2026-12-07T16:00:00+00:00")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found"),
     *     @OA\Response(response=422, description="Invalid settings")
     * )
     */
    public function check(Request $request, string $serverId): JsonResponse
    {
        $server = Server::where('server_id', $serverId)->firstOrFail();
        $this->authorize('viewMetrics', $server);

        $validated = $request->validate([
            'values' => 'required|array|max:50',
        ]);

        $scope = 'server:'.$serverId;

        return response()->json(array_merge(
            ['success' => true, 'scope' => $scope],
            $this->watch->detectDrift($scope, $validated['values'])
        ));
    }
}
