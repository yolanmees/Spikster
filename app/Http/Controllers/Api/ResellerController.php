<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ResellerDelegationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class ResellerController extends Controller
{
    public function __construct(protected ResellerDelegationService $delegation) {}

    public function index(): JsonResponse
    {
        $this->authorize('user.view');

        return response()->json([
            'success' => true,
            'resellers' => User::role('Reseller')->orderBy('name')->get(['id', 'name', 'email']),
            'customers' => User::role('Customer')->orderBy('name')->get(['id', 'name', 'email']),
            'customers_by_reseller' => $this->delegation->allAssignments(),
        ]);
    }

    public function assign(Request $request): JsonResponse
    {
        $this->authorize('user.edit');

        $data = $request->validate([
            'reseller_id' => 'required|integer|exists:users,id',
            'customer_id' => 'required|integer|exists:users,id',
        ]);

        $reseller = User::where('id', $data['reseller_id'])->firstOrFail();
        $customer = User::where('id', $data['customer_id'])->firstOrFail();

        try {
            $this->delegation->assignCustomerToReseller($reseller, $customer);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        AuditService::log(
            'reseller_customer_assigned',
            $customer,
            "Customer {$customer->email} assigned to reseller {$reseller->email}"
        );

        return response()->json(['success' => true, 'message' => 'Customer assigned to reseller']);
    }

    public function remove(Request $request): JsonResponse
    {
        $this->authorize('user.edit');

        $data = $request->validate([
            'reseller_id' => 'required|integer|exists:users,id',
            'customer_id' => 'required|integer|exists:users,id',
        ]);

        $reseller = User::where('id', $data['reseller_id'])->firstOrFail();
        $customer = User::where('id', $data['customer_id'])->firstOrFail();
        $this->delegation->removeCustomerFromReseller($reseller, $customer);

        AuditService::log(
            'reseller_customer_removed',
            $customer,
            "Customer {$customer->email} removed from reseller {$reseller->email}"
        );

        return response()->json(['success' => true, 'message' => 'Customer removed from reseller']);
    }

    public function stats(int $reseller_id): JsonResponse
    {
        $this->authorize('user.view');

        $reseller = User::findOrFail($reseller_id);
        if (! $reseller->hasRole('Reseller')) {
            return response()->json(['success' => false, 'message' => 'User is not a reseller'], 422);
        }

        return response()->json([
            'success' => true,
            'stats' => $this->delegation->getResellerStats($reseller),
        ]);
    }
}
