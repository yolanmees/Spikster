<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DnsZoneTemplate;
use App\Services\DomainService;
use App\Services\ZoneTemplateApplyService;
use App\Services\ZoneTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class ZoneTemplateController extends Controller
{
    public function __construct(
        protected DomainService $domains,
        protected ZoneTemplateService $templates,
        protected ZoneTemplateApplyService $applies
    ) {}

    /**
     * List all saved zone templates.
     *
     * @OA\Get(
     *     path="/dns/templates",
     *     summary="List zone templates",
     *     description="Returns all saved zone templates with their records and default TTL.",
     *     tags={"DNS"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Saved templates",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="templates", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated")
     * )
     */
    public function index(): JsonResponse
    {
        $templates = DnsZoneTemplate::query()->orderBy('name')->get()->map(fn (DnsZoneTemplate $template): array => [
            'id' => $template->id,
            'name' => $template->name,
            'description' => $template->description,
            'default_ttl' => $template->default_ttl,
            'records' => $template->records,
        ])->all();

        return response()->json([
            'success' => true,
            'templates' => $templates,
        ]);
    }

    /**
     * Save the current records of a zone as a reusable template.
     *
     * @OA\Post(
     *     path="/domains/{domain_id}/dns/templates",
     *     summary="Save a zone template",
     *     description="Stores the records and default TTL of a domain as a template. A template with the same name is refreshed.",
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
     *             required={"name"},
     *
     *             @OA\Property(property="name", type="string", maxLength=80, example="web"),
     *             @OA\Property(property="description", type="string", nullable=true, maxLength=255, example="Web records")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Template saved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="template", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=404, description="Domain not found"),
     *     @OA\Response(response=422, description="Invalid name or empty zone")
     * )
     */
    public function store(Request $request, string $domain_id): JsonResponse
    {
        $domain = $this->domains->getDomainById($domain_id);

        if (! $domain) {
            return $this->notFound();
        }

        $validated = $request->validate([
            'name' => 'required|string|max:80',
            'description' => 'nullable|string|max:255',
        ]);

        try {
            $template = $this->templates->save(
                $domain,
                $validated['name'],
                $validated['description'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'template' => [
                'id' => $template->id,
                'name' => $template->name,
                'description' => $template->description,
                'default_ttl' => $template->default_ttl,
                'records' => $template->records,
            ],
        ], 201);
    }

    /**
     * Apply a saved template to a domain after checking for conflicts.
     *
     * @OA\Post(
     *     path="/domains/{domain_id}/dns/templates/apply",
     *     summary="Apply a zone template",
     *     description="Stores the template records in the database and the local zone file. Conflicting records are refused and earlier records are rolled back.",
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
     *             required={"template_id"},
     *
     *             @OA\Property(property="template_id", type="integer", example=1)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Template applied",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="domain", type="string", example="example.com"),
     *             @OA\Property(property="applied", type="integer", example=2),
     *             @OA\Property(property="template", type="string", example="web")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=404, description="Domain or template not found"),
     *     @OA\Response(response=422, description="Broken template or conflicting records"),
     *     @OA\Response(response=500, description="Apply failed")
     * )
     */
    public function apply(Request $request, string $domain_id): JsonResponse
    {
        $domain = $this->domains->getDomainById($domain_id);

        if (! $domain) {
            return $this->notFound();
        }

        $validated = $request->validate([
            'template_id' => 'required|integer|exists:dns_zone_templates,id',
        ]);

        /** @var DnsZoneTemplate $template */
        $template = DnsZoneTemplate::findOrFail($validated['template_id']);

        try {
            $result = $this->applies->apply($domain, $template);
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
