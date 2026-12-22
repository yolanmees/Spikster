<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\RubyRuntimeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class RubyRuntimeController extends Controller
{
    public function __construct(protected RubyRuntimeService $runtime) {}

    /**
     * Show the Ruby runtime state of a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/ruby-runtime",
     *     summary="Show the Ruby runtime",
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
     *         description="Ruby runtime state",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", example="site_123"),
     *             @OA\Property(property="script", type="string, null", example="config.ru"),
     *             @OA\Property(property="port", type="integer, null", example=9292),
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
            'script' => $site->ruby_script,
            'port' => $site->ruby_port,
            'running' => (bool) $site->ruby_status,
        ]);
    }

    /**
     * Start or stop the Ruby app of a site.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/ruby-runtime",
     *     summary="Start or stop a Ruby app",
     *     description="Start runs the rackup file with Puma on the chosen port. Stop removes the supervisor entry. Only a file name in the site root is allowed.",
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
     *             @OA\Property(property="script", type="string", example="config.ru"),
     *             @OA\Property(property="port", type="integer", example=9292)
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
     *             @OA\Property(property="script", type="string, null", example="config.ru"),
     *             @OA\Property(property="port", type="integer, null", example=9292),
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
                'message' => trim($result['output']) !== '' ? $result['output'] : 'Could not run the Ruby app.',
            ], 500);
        }

        $fresh = $site->fresh() ?? $site;

        return response()->json([
            'success' => true,
            'script' => $fresh->ruby_script,
            'port' => $fresh->ruby_port,
            'running' => (bool) $fresh->ruby_status,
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
