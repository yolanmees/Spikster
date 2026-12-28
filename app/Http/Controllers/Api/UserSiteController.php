<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserSiteAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserSiteController extends Controller
{
    /**
     * List the sites shared with the signed in user.
     *
     * @OA\Get(
     *     path="/me/sites",
     *     summary="List my sites",
     *     description="Returns every active site grant of the signed in user with its access level. Expired grants are left out.",
     *     tags={"Sites"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Sites of the signed in user",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="sites", type="array",
     *
     *                 @OA\Items(
     *
     *                     @OA\Property(property="site_id", type="string", example="site_123"),
     *                     @OA\Property(property="domain", type="string", example="example.com"),
     *                     @OA\Property(property="username", type="string", example="u1234567"),
     *                     @OA\Property(property="access_level", type="string", example="full"),
     *                     @OA\Property(property="granted_at", type="string", example="2026-12-07T10:00:00+00:00")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $grants = UserSiteAccess::query()
            ->with('site')
            ->where('user_id', Auth::id() ?? 0)
            ->whereHas('site', fn ($query) => $query->where('panel', false))
            ->active()
            ->orderBy('granted_at')
            ->get();

        return response()->json([
            'success' => true,
            'sites' => $grants->map(fn (UserSiteAccess $grant) => [
                'site_id' => $grant->site?->site_id,
                'domain' => $grant->site?->domain,
                'username' => $grant->site?->username,
                'access_level' => $grant->access_level,
                'granted_at' => $grant->granted_at->toIso8601String(),
            ])->all(),
        ]);
    }
}
