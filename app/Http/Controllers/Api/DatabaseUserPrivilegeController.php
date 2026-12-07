<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DatabaseUserLink;
use App\Models\Site;
use App\Services\DatabaseUserPrivilegeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DatabaseUserPrivilegeController extends Controller
{
    public function __construct(protected DatabaseUserPrivilegeService $privileges) {}

    /**
     * Change the rights of one database user on one database.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/databases/links/{link_id}/privileges",
     *     summary="Change database user rights",
     *     description="Rights levels: read gives SELECT only. write gives INSERT, UPDATE and DELETE. admin gives all rights. all is the old name for admin and stays valid for older links. The link changes only after MySQL accepts the grant.",
     *     tags={"Database"},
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
     *     @OA\Parameter(
     *         name="link_id",
     *         in="path",
     *         required=true,
     *         description="Database user link identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"privileges"},
     *
     *             @OA\Property(property="privileges", type="string", enum={"read", "write", "admin", "all"}, example="write", description="read: SELECT only. write: INSERT, UPDATE, DELETE. admin: all rights. all: old name for admin, kept for older links.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Rights updated",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Database user rights updated."),
     *             @OA\Property(property="link_id", type="integer", example=12),
     *             @OA\Property(property="privileges", type="string", example="write")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No database permission"),
     *     @OA\Response(response=404, description="Site or link not found"),
     *     @OA\Response(response=422, description="Invalid rights or MySQL refused the change")
     * )
     */
    public function update(Request $request, string $site_id, string $link_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageDatabases', $site);

        $validated = $request->validate([
            'privileges' => ['required', 'string', 'in:all,admin,read,write'],
        ]);

        $link = DatabaseUserLink::with(['database', 'databaseUser'])->findOrFail($link_id);

        if (
            (string) ($link->database?->site_id) !== (string) $site_id
            || (string) ($link->databaseUser?->site_id) !== (string) $site_id
        ) {
            abort(404);
        }

        $result = $this->privileges->set($link, (string) $validated['privileges']);

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'link_id' => $link->id,
            'privileges' => $link->privileges,
        ]);
    }
}
