<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HostingPlan;
use App\Models\User;
use App\Services\AuditService;
use App\Services\PlanQuotaService;
use App\Services\ResellerDelegationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HostingPlanController extends Controller
{
    public function __construct(
        protected PlanQuotaService $quotas,
        protected ResellerDelegationService $delegation
    ) {}

    public function index(): JsonResponse
    {
        $this->authorize('user.view');

        return response()->json([
            'success' => true,
            'plans' => HostingPlan::query()->orderBy('name')->get(),
            'assignments' => User::query()->whereNotNull('hosting_plan_id')
                ->get(['id', 'name', 'email', 'hosting_plan_id']),
            'customers' => User::query()->role('Customer')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('user.create');
        $data = $this->validatePlan($request);
        $plan = HostingPlan::query()->create($data);

        AuditService::log('hosting_plan_created', $plan, 'Plan '.$plan->name.' created');

        return response()->json(['success' => true, 'plan' => $plan], 201);
    }

    public function update(Request $request, HostingPlan $hostingPlan): JsonResponse
    {
        $this->authorize('user.edit');
        $data = $this->validatePlan($request, $hostingPlan->id);
        $hostingPlan->update($data);

        AuditService::log('hosting_plan_updated', $hostingPlan, 'Plan '.$hostingPlan->name.' updated');

        return response()->json(['success' => true, 'plan' => $hostingPlan]);
    }

    public function assign(Request $request): JsonResponse
    {
        $this->authorize('user.edit');

        $data = $request->validate([
            'customer_id' => 'required|integer|exists:users,id',
            'plan_id' => 'nullable|integer|exists:hosting_plans,id',
        ]);

        $customer = User::query()->findOrFail($data['customer_id']);
        if (! $customer->hasRole('Customer')) {
            return response()->json(['success' => false, 'message' => 'User is not a customer'], 422);
        }

        $caller = $request->user();
        if ($caller->hasRole('Reseller') && ! $caller->hasRole('Admin') && ! $caller->hasRole('Super Admin')) {
            if (! $this->delegation->canResellerManageCustomer($caller, $customer)) {
                return response()->json(['success' => false, 'message' => 'Customer is not linked to this reseller'], 422);
            }
        }

        $oldPlanId = $customer->hosting_plan_id;
        $customer->update(['hosting_plan_id' => $data['plan_id']]);

        AuditService::log('hosting_plan_assigned', $customer, 'Plan assigned to '.$customer->email, [
            'hosting_plan_id' => $oldPlanId,
        ], [
            'hosting_plan_id' => $customer->hosting_plan_id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Plan assigned',
            'quota' => $this->quotas->report($customer->refresh()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePlan(Request $request, ?int $planId = null): array
    {
        $unique = 'unique:hosting_plans,name';
        if ($planId !== null) {
            $unique .= ','.$planId;
        }

        return $request->validate([
            'name' => 'required|string|max:120|'.$unique,
            'description' => 'nullable|string|max:500',
            'max_sites' => 'nullable|integer|min:0|max:100000',
            'max_databases' => 'nullable|integer|min:0|max:100000',
            'max_mailboxes' => 'nullable|integer|min:0|max:100000',
            'max_disk_gb' => 'nullable|integer|min:0|max:1000000',
            'active' => 'boolean',
        ]);
    }
}
