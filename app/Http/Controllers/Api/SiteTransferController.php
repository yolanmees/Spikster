<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\User;
use App\Services\ResellerDelegationService;
use App\Services\SiteTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SiteTransferController extends Controller
{
    public function __construct(
        protected SiteTransferService $transfer,
        protected ResellerDelegationService $delegation
    ) {}

    /**
     * Move a site to another customer. No payment or subscription is involved.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/transfer",
     *     summary="Move a site to another customer",
     *     description="Moves the full access grant of one site to another customer. Limited and read only grants stay in place. A reseller may only move sites and customers linked to that reseller.",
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
     *             required={"customer_id"},
     *
     *             @OA\Property(property="customer_id", type="integer", example=12)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Site moved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", example="site_123"),
     *             @OA\Property(property="previous_owner", type="object", nullable=true,
     *                 @OA\Property(property="id", type="integer", example=4),
     *                 @OA\Property(property="email", type="string", example="old@example.com")
     *             ),
     *             @OA\Property(property="new_owner", type="object",
     *                 @OA\Property(property="id", type="integer", example=12),
     *                 @OA\Property(property="email", type="string", example="new@example.com")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid customer or site")
     * )
     */
    public function transfer(Request $request, string $site_id): JsonResponse
    {
        $this->authorize('user.edit');

        $site = Site::query()->where('site_id', $site_id)->firstOrFail();

        $data = $request->validate([
            'customer_id' => 'required|integer|exists:users,id',
        ]);

        /** @var User $customer */
        $customer = User::query()->findOrFail($data['customer_id']);
        $caller = $request->user();

        if ($caller instanceof User && $caller->hasRole('Reseller') && ! $caller->hasRole('Admin') && ! $caller->hasRole('Super Admin')) {
            if (! $this->delegation->canResellerManageSite($caller, $site)
                || ! $this->delegation->canResellerManageCustomer($caller, $customer)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Site or customer is not linked to this reseller',
                ], 422);
            }
        }

        try {
            /** @var User|null $callerUser */
            $callerUser = $caller instanceof User ? $caller : null;
            $previousOwner = $this->transfer->transfer($site, $customer, $callerUser);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'site_id' => $site->site_id,
            'previous_owner' => $this->ownerData($previousOwner),
            'new_owner' => $this->ownerData($customer),
        ]);
    }

    /**
     * @return array{id: int, email: string}|null
     */
    private function ownerData(?User $owner): ?array
    {
        if (! $owner instanceof User) {
            return null;
        }

        return ['id' => $owner->id, 'email' => $owner->email];
    }
}
