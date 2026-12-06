<?php

namespace App\Http\Controllers\Server;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\DaemonService;
use Illuminate\Http\JsonResponse;

class DiskController extends Controller
{
    public function __construct(protected DaemonService $daemon) {}

    /**
     * List mounted file systems on a server.
     *
     * @OA\Get(
     *     path="/servers/{server_id}/disks",
     *     summary="List server disks and mounts",
     *     description="Returns the mounted file systems with size, used, free and use percent. The daemon runs a read only df command on the server.",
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
     *         description="Mounted file systems",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="total", type="integer", example=2),
     *             @OA\Property(property="disks", type="array",
     *
     *                 @OA\Items(
     *
     *                     @OA\Property(property="filesystem", type="string", example="/dev/sda1"),
     *                     @OA\Property(property="size_bytes", type="integer", example=107374182400),
     *                     @OA\Property(property="used_bytes", type="integer", example=53687091200),
     *                     @OA\Property(property="free_bytes", type="integer", example=53687091200),
     *                     @OA\Property(property="use_percent", type="integer", example=50),
     *                     @OA\Property(property="mount_point", type="string", example="/")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found"),
     *     @OA\Response(response=500, description="Daemon unavailable or invalid output")
     * )
     */
    public function index(string $server_id): JsonResponse
    {
        $server = Server::where('server_id', $server_id)->where('status', 1)->first();

        if (! $server) {
            abort(404, 'Server not found');
        }

        $this->authorize('viewMetrics', $server);

        try {
            $result = $this->daemon->send('server.disk-list');
        } catch (\Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Could not read the disk list from the daemon.',
            ], 500);
        }

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Could not read the disk list from the daemon.',
            ], 500);
        }

        $decoded = json_decode((string) ($result['output'] ?? ''), true);
        if (! is_array($decoded) || ! is_array($decoded['disks'] ?? null)) {
            return response()->json([
                'success' => false,
                'message' => 'The daemon returned an invalid disk list.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'total' => $decoded['total'] ?? count($decoded['disks']),
            'disks' => array_values($decoded['disks']),
        ]);
    }
}
