<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CloudflareSyncService;
use App\Services\DomainService;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use RuntimeException;

class CloudflareDnsSyncController extends Controller
{
    public function __construct(
        protected DomainService $domains,
        protected CloudflareSyncService $sync
    ) {}

    /**
     * Preview a Cloudflare DNS sync.
     *
     * @OA\Get(
     *     path="/domains/{domain_id}/dns/cloudflare/preview",
     *     summary="Preview a Cloudflare DNS sync",
     *     description="Shows which Cloudflare records would be created, updated or deleted for this domain. No changes are made.",
     *     tags={"DNS"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="domain_id",
     *         in="path",
     *         required=true,
     *         description="Domain identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Planned changes",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="zone", type="string", example="example.com"),
     *             @OA\Property(property="mode", type="string", example="preview"),
     *             @OA\Property(property="changes", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="created", type="integer", example=0),
     *             @OA\Property(property="updated", type="integer", example=1),
     *             @OA\Property(property="deleted", type="integer", example=0),
     *             @OA\Property(property="kept", type="integer", example=2),
     *             @OA\Property(property="skipped", type="integer", example=0)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=404, description="Domain not found"),
     *     @OA\Response(response=422, description="Cloudflare is not configured or the domain is invalid")
     * )
     */
    public function preview(string $domain_id): JsonResponse
    {
        $domain = $this->domains->getDomainById($domain_id);

        if (! $domain) {
            return $this->error('Domain not found', 404);
        }

        try {
            $result = $this->sync->preview($domain);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return response()->json(array_merge(['success' => true], $result));
    }

    /**
     * Sync a DNS zone to Cloudflare.
     *
     * @OA\Post(
     *     path="/domains/{domain_id}/dns/cloudflare/sync",
     *     summary="Sync a DNS zone to Cloudflare",
     *     description="Creates, updates and removes Cloudflare records for this domain. Only records tagged by Spikster are removed.",
     *     tags={"DNS"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="domain_id",
     *         in="path",
     *         required=true,
     *         description="Domain identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Sync finished",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="zone", type="string", example="example.com"),
     *             @OA\Property(property="mode", type="string", example="live"),
     *             @OA\Property(property="changes", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="created", type="integer", example=1),
     *             @OA\Property(property="updated", type="integer", example=0),
     *             @OA\Property(property="deleted", type="integer", example=0),
     *             @OA\Property(property="kept", type="integer", example=2),
     *             @OA\Property(property="skipped", type="integer", example=0)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=404, description="Domain not found"),
     *     @OA\Response(response=422, description="Cloudflare is not configured or the domain is invalid"),
     *     @OA\Response(response=500, description="Cloudflare rejected a change")
     * )
     */
    public function sync(string $domain_id): JsonResponse
    {
        $domain = $this->domains->getDomainById($domain_id);

        if (! $domain) {
            return $this->error('Domain not found', 404);
        }

        try {
            $result = $this->sync->sync($domain);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return response()->json(array_merge(['success' => true], $result));
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], $status);
    }
}
