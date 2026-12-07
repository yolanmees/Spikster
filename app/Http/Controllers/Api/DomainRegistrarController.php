<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DomainRegistrarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class DomainRegistrarController extends Controller
{
    public function __construct(protected DomainRegistrarService $registrars) {}

    /**
     * List the registrars that can place orders.
     *
     * @OA\Get(
     *     path="/domains/registrars",
     *     summary="List domain registrars",
     *     tags={"Domains"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Available registrars",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="providers", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated")
     * )
     */
    public function providers(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'providers' => $this->registrars->providers(),
        ]);
    }

    /**
     * Register a domain at a registrar. This places a real order.
     *
     * @OA\Post(
     *     path="/domains/register",
     *     summary="Register a domain",
     *     description="Places a paid order at the chosen registrar. Confirm must be true.",
     *     tags={"Domains"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"domain", "confirm"},
     *
     *             @OA\Property(property="domain", type="string", example="example.nl"),
     *             @OA\Property(property="provider", type="string", example="transip"),
     *             @OA\Property(property="nameservers", type="array", @OA\Items(type="string"), example={"ns1.example.com", "ns2.example.com"}),
     *             @OA\Property(property="confirm", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Order result",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="provider", type="string", example="transip"),
     *             @OA\Property(property="domain", type="string", example="example.nl"),
     *             @OA\Property(property="status", type="string", example="ordered"),
     *             @OA\Property(property="message", type="string", example="Domain order placed with TransIP.")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=422, description="Invalid input or registrar error")
     * )
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'provider' => ['nullable', 'string', 'max:50'],
            'nameservers' => ['nullable', 'array', 'max:13'],
            'nameservers.*' => ['string', 'max:253'],
            'confirm' => ['required', 'accepted'],
        ]);

        try {
            $result = $this->registrars->register(
                $validated['domain'],
                $validated['provider'] ?? null,
                $validated['nameservers'] ?? [],
                true
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(array_merge(['success' => true], $result));
    }

    /**
     * Transfer a domain to a registrar. This places a real order.
     *
     * @OA\Post(
     *     path="/domains/transfer",
     *     summary="Transfer a domain",
     *     description="Starts a paid transfer at the chosen registrar with the code from the current registrar.",
     *     tags={"Domains"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"domain", "auth_code", "confirm"},
     *
     *             @OA\Property(property="domain", type="string", example="example.nl"),
     *             @OA\Property(property="auth_code", type="string", example="secret-transfer-code"),
     *             @OA\Property(property="provider", type="string", example="transip"),
     *             @OA\Property(property="nameservers", type="array", @OA\Items(type="string"), example={"ns1.example.com"}),
     *             @OA\Property(property="confirm", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Order result",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="provider", type="string", example="transip"),
     *             @OA\Property(property="domain", type="string", example="example.nl"),
     *             @OA\Property(property="action", type="string", example="transfer"),
     *             @OA\Property(property="message", type="string", example="Transfer order placed with TransIP.")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=422, description="Invalid input or registrar error")
     * )
     */
    public function transfer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'auth_code' => ['required', 'string', 'max:255'],
            'provider' => ['nullable', 'string', 'max:50'],
            'nameservers' => ['nullable', 'array', 'max:13'],
            'nameservers.*' => ['string', 'max:253'],
            'confirm' => ['required', 'accepted'],
        ]);

        try {
            $result = $this->registrars->transfer(
                $validated['domain'],
                $validated['auth_code'],
                $validated['provider'] ?? null,
                $validated['nameservers'] ?? [],
                true
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(array_merge(['success' => true], $result));
    }
}
