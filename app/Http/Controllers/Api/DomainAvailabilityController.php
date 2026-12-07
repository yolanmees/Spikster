<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DomainAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class DomainAvailabilityController extends Controller
{
    public function __construct(protected DomainAvailabilityService $availability) {}

    /**
     * Check whether a domain name looks free before it is added to the panel.
     *
     * @OA\Post(
     *     path="/domains/availability",
     *     summary="Check if a domain name is free",
     *     description="Looks up the name in the public RDAP directory. A missing record means the name looks free. Registration is not done here.",
     *     tags={"Domains"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"domain"},
     *
     *             @OA\Property(property="domain", type="string", example="example.com")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Lookup result",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="domain", type="string", example="example.com"),
     *             @OA\Property(property="status", type="string", enum={"available", "registered", "unknown"}, example="available"),
     *             @OA\Property(property="message", type="string", example="This name looks free. Check with a registrar before you buy it.")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=422, description="Invalid domain name")
     * )
     */
    public function check(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
        ]);

        try {
            $result = $this->availability->check($validated['domain']);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json(array_merge(['success' => true], $result));
    }
}
