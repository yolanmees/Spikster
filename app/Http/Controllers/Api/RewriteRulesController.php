<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\RewriteRulesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RewriteRulesController extends Controller
{
    public function __construct(protected RewriteRulesService $rules) {}

    /**
     * List the rewrite rules of a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/rewrite-rules",
     *     summary="List site rewrite rules",
     *     description="Returns the safe path to path rewrite rules of one site. Only users with the manageFiles permission can use this call.",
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
     *         description="Rewrite rules",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="rules", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function index(string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('manageFiles', $site);

        return response()->json([
            'success' => true,
            'rules' => RewriteRulesService::rules($site),
        ]);
    }

    /**
     * Replace the rewrite rules of a site.
     *
     * @OA\Put(
     *     path="/sites/{site_id}/rewrite-rules",
     *     summary="Save site rewrite rules",
     *     description="Replaces all rewrite rules of one site. Each rule maps a request path to another path on the same site. Only users with the manageFiles permission can use this call.",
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
     *             required={"rules"},
     *
     *             @OA\Property(property="rules", type="array", @OA\Items(
     *                 @OA\Property(property="source", type="string", example="/old/path"),
     *                 @OA\Property(property="target", type="string", example="/new/path")
     *             ))
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Rewrite rules saved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Rewrite rules saved."),
     *             @OA\Property(property="rules", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid rules or failed daemon call")
     * )
     */
    public function update(Request $request, string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('manageFiles', $site);

        $validated = $request->validate([
            'rules' => 'required|array|max:'.RewriteRulesService::MAX_RULES,
            'rules.*.source' => 'required|string|max:128',
            'rules.*.target' => 'required|string|max:128',
        ]);

        try {
            /** @var array<mixed> $rules */
            $rules = $validated['rules'];
            if (! $this->rules->save($site, $rules)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not save rewrite rules. Check the daemon and nginx config.',
                ], 422);
            }
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Rewrite rules saved.',
            'rules' => RewriteRulesService::rules($site->fresh() ?? $site),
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
