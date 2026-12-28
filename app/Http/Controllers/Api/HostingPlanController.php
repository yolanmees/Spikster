<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\PlanLimitException;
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

        /** @var User $customer */
        $customer = User::query()->findOrFail($data['customer_id']);
        if (! $customer->hasRole('Customer')) {
            return response()->json(['success' => false, 'message' => 'User is not a customer'], 422);
        }

        $caller = $request->user();
        if (! $caller || ! $this->canManageCustomer($caller, $customer)) {
            return response()->json(['success' => false, 'message' => 'Customer is not linked to this reseller'], 422);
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
     * Change a customer plan with a usage check.
     *
     * @OA\Post(
     *     path="/hosting-plans/change",
     *     summary="Change a customer plan",
     *     description="Moves a customer to another plan. A downgrade is refused when current usage is above the new limits. Send a null plan id to remove the limit. A reseller may only change plans for linked customers.",
     *     tags={"Hosting plan"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"customer_id"},
     *
     *             @OA\Property(property="customer_id", type="integer", example=34),
     *             @OA\Property(property="plan_id", type="integer", nullable=true, example=2)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Plan changed",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Plan changed to Pro"),
     *             @OA\Property(property="quota", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=422, description="Validation failed, plan not active or usage too high")
     * )
     */
    public function change(Request $request): JsonResponse
    {
        $this->authorize('user.edit');

        $data = $request->validate([
            'customer_id' => 'required|integer|exists:users,id',
            'plan_id' => 'nullable|integer|exists:hosting_plans,id',
        ]);

        /** @var User $customer */
        $customer = User::query()->findOrFail($data['customer_id']);
        if (! $customer->hasRole('Customer')) {
            return response()->json(['success' => false, 'message' => 'User is not a customer'], 422);
        }

        $caller = $request->user();
        if (! $caller || ! $this->canManageCustomer($caller, $customer)) {
            return response()->json(['success' => false, 'message' => 'Customer is not linked to this reseller'], 422);
        }

        /** @var HostingPlan|null $plan */
        $plan = $data['plan_id'] === null ? null : HostingPlan::query()->findOrFail($data['plan_id']);
        if ($plan !== null && ! $plan->active) {
            return response()->json(['success' => false, 'message' => 'Plan is not active'], 422);
        }

        try {
            $this->quotas->assertCanChangePlan($customer, $plan);
        } catch (PlanLimitException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $oldPlanId = $customer->hosting_plan_id;
        $customer->update(['hosting_plan_id' => $plan?->id]);

        AuditService::log('hosting_plan_changed', $customer, 'Plan changed for '.$customer->email, [
            'hosting_plan_id' => $oldPlanId,
        ], [
            'hosting_plan_id' => $customer->hosting_plan_id,
        ]);

        return response()->json([
            'success' => true,
            'message' => $plan === null ? 'Plan removed' : 'Plan changed to '.$plan->name,
            'quota' => $this->quotas->report($customer->refresh()),
        ]);
    }

    private function canManageCustomer(User $caller, User $customer): bool
    {
        if ($caller->hasRole('Admin') || $caller->hasRole('Super Admin')) {
            return true;
        }

        if (! $caller->hasRole('Reseller')) {
            return true;
        }

        return $this->delegation->canResellerManageCustomer($caller, $customer);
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
