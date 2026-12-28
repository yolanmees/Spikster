<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\PythonRuntimeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class PythonRuntimeController extends Controller
{
    public function __construct(protected PythonRuntimeService $runtime) {}

    /**
     * Show the Python runtime state of a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/python-runtime",
     *     summary="Show the Python runtime",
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
     *         description="Python runtime state",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", example="site_123"),
     *             @OA\Property(property="script", type="string, null", example="app.py"),
     *             @OA\Property(property="port", type="integer, null", example=8000),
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
            'script' => $site->python_script,
            'port' => $site->python_port,
            'running' => (bool) $site->python_status,
        ]);
    }

    /**
     * Start or stop the Python app of a site.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/python-runtime",
     *     summary="Start or stop a Python app",
     *     description="Start runs the script with gunicorn on the chosen port. Stop removes the supervisor entry. Only a file name in the site root is allowed.",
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
     *             @OA\Property(property="script", type="string", example="app.py"),
     *             @OA\Property(property="port", type="integer", example=8000)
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
     *             @OA\Property(property="script", type="string, null", example="app.py"),
     *             @OA\Property(property="port", type="integer, null", example=8000),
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
                'message' => trim($result['output']) !== '' ? $result['output'] : 'Could not run the Python app.',
            ], 500);
        }

        $fresh = $site->fresh() ?? $site;

        return response()->json([
            'success' => true,
            'script' => $fresh->python_script,
            'port' => $fresh->python_port,
            'running' => (bool) $fresh->python_status,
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
