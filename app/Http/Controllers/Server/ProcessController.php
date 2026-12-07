<?php

namespace App\Http\Controllers\Server;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\DaemonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProcessController extends Controller
{
    private const SORT_FIELDS = ['pid', 'user', 'cpu', 'memory', 'time', 'command'];

    private const SIGNALS = ['TERM', 'KILL', 'INT'];

    public function __construct(protected DaemonService $daemon) {}

    /**
     * List running processes on a server.
     *
     * @OA\Get(
     *     path="/servers/{server_id}/processes",
     *     summary="List server processes",
     *     description="Returns the process table sorted by the chosen field. The daemon reads ps on the server.",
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
     *     @OA\Parameter(
     *         name="sort",
     *         in="query",
     *         required=false,
     *         description="Sort field: pid, user, cpu, memory, time or command",
     *
     *         @OA\Schema(type="string", example="cpu")
     *     ),
     *
     *     @OA\Parameter(
     *         name="direction",
     *         in="query",
     *         required=false,
     *         description="Sort direction: asc or desc",
     *
     *         @OA\Schema(type="string", example="desc")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Process table",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="sort", type="string", example="cpu"),
     *             @OA\Property(property="direction", type="string", example="desc"),
     *             @OA\Property(property="total", type="integer", example=42),
     *             @OA\Property(property="processes", type="array",
     *
     *                 @OA\Items(
     *
     *                     @OA\Property(property="pid", type="integer", example=1234),
     *                     @OA\Property(property="user", type="string", example="webuser"),
     *                     @OA\Property(property="cpu_percent", type="number", example=9.5),
     *                     @OA\Property(property="memory_percent", type="number", example=2.4),
     *                     @OA\Property(property="time", type="string", example="1:23"),
     *                     @OA\Property(property="command", type="string", example="php-fpm: pool webuser")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found"),
     *     @OA\Response(response=500, description="Daemon unavailable")
     * )
     */
    public function index(string $server_id, Request $request): JsonResponse
    {
        $server = $this->findServer($server_id);
        $this->authorize('viewMetrics', $server);

        $sort = $request->query('sort', 'cpu');
        $sort = is_string($sort) && in_array($sort, self::SORT_FIELDS, true) ? $sort : 'cpu';

        $direction = $request->query('direction', 'desc');
        $direction = $direction === 'asc' ? 'asc' : 'desc';

        try {
            $result = $this->daemon->send('server.process-list', [
                'sort' => $sort,
                'desc' => $direction === 'desc' ? 'true' : 'false',
            ]);
        } catch (\Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Could not read the process list from the daemon.',
            ], 500);
        }

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Could not read the process list from the daemon.',
            ], 500);
        }

        $processes = json_decode((string) ($result['output'] ?? ''), true);
        if (! is_array($processes) || ! isset($processes['processes']) || ! is_array($processes['processes'])) {
            return response()->json([
                'success' => false,
                'message' => 'The daemon returned an invalid process list.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'sort' => $sort,
            'direction' => $direction,
            'total' => $processes['total'] ?? count($processes['processes']),
            'processes' => $processes['processes'],
        ]);
    }

    /**
     * Send a signal to one process on a server.
     *
     * @OA\Post(
     *     path="/servers/{server_id}/processes/kill",
     *     summary="Signal a server process",
     *     description="Sends TERM, KILL or INT to one numeric process id. Only that pid is signaled.",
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
     *             required={"pid"},
     *
     *             @OA\Property(property="pid", type="integer", example=1234),
     *             @OA\Property(property="signal", type="string", enum={"TERM", "KILL", "INT"}, example="TERM")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Signal sent",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="pid", type="integer", example=1234),
     *             @OA\Property(property="signal", type="string", example="TERM")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found"),
     *     @OA\Response(response=422, description="Invalid pid or signal"),
     *     @OA\Response(response=500, description="Daemon unavailable")
     * )
     */
    public function kill(string $server_id, Request $request): JsonResponse
    {
        $server = $this->findServer($server_id);
        $this->authorize('manageServices', $server);

        $validated = $request->validate([
            'pid' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'signal' => ['sometimes', 'string', 'in:'.implode(',', self::SIGNALS)],
        ]);

        $pid = (string) $validated['pid'];
        $signal = $validated['signal'] ?? 'TERM';

        try {
            $result = $this->daemon->send('server.process-kill', [
                'pid' => $pid,
                'signal' => $signal,
            ]);
        } catch (\Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Could not signal the process.',
            ], 500);
        }

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Could not signal the process. Check the daemon or the process id.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'pid' => $validated['pid'],
            'signal' => $signal,
        ]);
    }

    private function findServer(string $server_id): Server
    {
        $server = Server::where('server_id', $server_id)->where('status', 1)->first();

        if (! $server) {
            abort(404, 'Server not found');
        }

        return $server;
    }
}
