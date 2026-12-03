<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DomainService;
use App\Services\ZoneImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class DnsImportController extends Controller
{
    public function __construct(
        protected DomainService $domains,
        protected ZoneImportService $imports
    ) {}

    /**
     * Check a BIND zone file without changing any records.
     *
     * @OA\Post(
     *     path="/domains/{domain_id}/dns/import/preview",
     *     summary="Preview a BIND zone import",
     *     description="Parses the zone text and reports records, default TTL, SOA settings and conflicts. Nothing is written.",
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
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"zone_text"},
     *
     *             @OA\Property(property="zone_text", type="string", example="$TTL 3600\nwww IN A 192.0.2.10")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Preview of the zone",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="domain", type="string", example="example.com"),
     *             @OA\Property(property="default_ttl", type="integer", nullable=true, example=3600),
     *             @OA\Property(property="soa", type="object", nullable=true),
     *             @OA\Property(property="records", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="conflicts", type="array", @OA\Items(type="string"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=404, description="Domain not found"),
     *     @OA\Response(response=422, description="Invalid zone text")
     * )
     */
    public function preview(Request $request, string $domain_id): JsonResponse
    {
        $domain = $this->domains->getDomainById($domain_id);

        if (! $domain) {
            return $this->notFound();
        }

        $validated = $request->validate([
            'zone_text' => 'required|string|max:65536',
        ]);

        try {
            $preview = $this->imports->preview($domain, $validated['zone_text']);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json(array_merge(
            ['success' => true, 'domain' => $domain->domain],
            $preview
        ));
    }

    /**
     * Import a BIND zone file into the records of a domain.
     *
     * @OA\Post(
     *     path="/domains/{domain_id}/dns/import",
     *     summary="Import a BIND zone",
     *     description="Stores the records from the zone text in the database and the local zone file. Conflicting records are refused and earlier records are rolled back.",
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
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"zone_text"},
     *
     *             @OA\Property(property="zone_text", type="string", example="$TTL 3600\nwww IN A 192.0.2.10")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Records imported",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="domain", type="string", example="example.com"),
     *             @OA\Property(property="imported", type="integer", example=2),
     *             @OA\Property(property="default_ttl", type="integer", example=3600),
     *             @OA\Property(property="soa_updated", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=404, description="Domain not found"),
     *     @OA\Response(response=422, description="Invalid zone text or conflicting records"),
     *     @OA\Response(response=500, description="Zone import failed")
     * )
     */
    public function store(Request $request, string $domain_id): JsonResponse
    {
        $domain = $this->domains->getDomainById($domain_id);

        if (! $domain) {
            return $this->notFound();
        }

        $validated = $request->validate([
            'zone_text' => 'required|string|max:65536',
        ]);

        try {
            $result = $this->imports->import($domain, $validated['zone_text']);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }

        return response()->json(array_merge(
            ['success' => true, 'domain' => $domain->domain],
            $result
        ));
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Domain not found',
        ], 404);
    }
}
