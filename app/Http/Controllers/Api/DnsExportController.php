<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DomainService;
use App\Services\ZoneExportService;
use Illuminate\Http\JsonResponse;

class DnsExportController extends Controller
{
    public function __construct(
        protected DomainService $domains,
        protected ZoneExportService $export
    ) {}

    /**
     * Return the DNS zone of a domain as a BIND zone file.
     *
     * @OA\Get(
     *     path="/domains/{domain_id}/dns/export",
     *     summary="Export a DNS zone",
     *     description="Returns the stored DNS records as a BIND zone file. The zone uses the default TTL and SOA settings of the domain.",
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
     *         description="BIND zone file",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="domain", type="string", example="example.com"),
     *             @OA\Property(property="filename", type="string", example="example.com.zone"),
     *             @OA\Property(property="zone", type="string", example="$TTL 3600")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=404, description="Domain not found")
     * )
     */
    public function show(string $domain_id): JsonResponse
    {
        $domain = $this->domains->getDomainById($domain_id);

        if (! $domain) {
            return response()->json([
                'success' => false,
                'message' => 'Domain not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'domain' => $domain->domain,
            'filename' => $this->export->filename($domain),
            'zone' => $this->export->zone($domain),
        ]);
    }
}
