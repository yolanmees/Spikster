<?php

namespace Tests\Feature;

use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\ResellerDelegationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HostingPlanApiTest extends TestCase
{
    use RefreshDatabase;

    private array $adminHeaders;

    private array $customerHeaders;

    private User $customerUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create()->assignRole('Super Admin');
        $this->adminHeaders = ['Authorization' => 'Bearer '.$admin->createToken('plan-test')->plainTextToken];

        $this->customerUser = User::factory()->create()->assignRole('Customer');
        $this->customerHeaders = ['Authorization' => 'Bearer '.$this->customerUser->createToken('plan-customer-test')->plainTextToken];
    }

    public function test_index_lists_plans_customers_and_assignments(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter', 'max_sites' => 2]);
        $this->customerUser->update(['hosting_plan_id' => $plan->id]);

        $this->getJson('/api/hosting-plans', $this->adminHeaders)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['name' => 'Starter'])
            ->assertJsonPath('assignments.0.hosting_plan_id', $plan->id);
    }

    public function test_store_creates_a_plan_with_limits(): void
    {
        $this->postJson('/api/hosting-plans', [
            'name' => 'Pro',
            'description' => 'For bigger customers',
            'max_sites' => 10,
            'max_databases' => 20,
            'max_mailboxes' => 50,
            'max_disk_gb' => 100,
        ], $this->adminHeaders)
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('plan.max_sites', 10);

        $this->assertDatabaseHas('hosting_plans', ['name' => 'Pro', 'max_mailboxes' => 50]);
    }

    public function test_store_rejects_a_duplicate_name(): void
    {
        HostingPlan::query()->create(['name' => 'Starter']);

        $this->postJson('/api/hosting-plans', ['name' => 'Starter'], $this->adminHeaders)
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');
    }

    public function test_update_can_deactivate_a_plan(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter', 'max_sites' => 1]);

        $this->putJson('/api/hosting-plans/'.$plan->id, [
            'name' => 'Starter',
            'max_sites' => 1,
            'active' => false,
        ], $this->adminHeaders)
            ->assertOk()
            ->assertJsonPath('plan.active', false);

        $this->assertDatabaseHas('hosting_plans', ['id' => $plan->id, 'active' => false]);
    }

    public function test_assign_sets_a_plan_on_a_customer_and_returns_usage(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter', 'max_sites' => 2]);
        $customer = User::factory()->create()->assignRole('Customer');

        $this->postJson('/api/hosting-plans/assign', [
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
        ], $this->adminHeaders)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('quota.plan', 'Starter')
            ->assertJsonPath('quota.limits.max_sites', 2);

        $this->assertDatabaseHas('users', ['id' => $customer->id, 'hosting_plan_id' => $plan->id]);
    }

    public function test_assign_can_remove_a_plan(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter']);
        $customer = User::factory()->create(['hosting_plan_id' => $plan->id])->assignRole('Customer');

        $this->postJson('/api/hosting-plans/assign', [
            'customer_id' => $customer->id,
            'plan_id' => null,
        ], $this->adminHeaders)->assertOk()->assertJsonPath('quota.plan', null);

        $this->assertDatabaseHas('users', ['id' => $customer->id, 'hosting_plan_id' => null]);
    }

    public function test_assign_rejects_a_user_without_the_customer_role(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter']);
        $notCustomer = User::factory()->create()->assignRole('Reseller');

        $this->postJson('/api/hosting-plans/assign', [
            'customer_id' => $notCustomer->id,
            'plan_id' => $plan->id,
        ], $this->adminHeaders)->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_reseller_can_assign_only_to_linked_customers(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter']);
        $reseller = User::factory()->create()->assignRole('Reseller');
        $headers = ['Authorization' => 'Bearer '.$reseller->createToken('plan-reseller-test')->plainTextToken];
        $linked = User::factory()->create()->assignRole('Customer');
        $other = User::factory()->create()->assignRole('Customer');
        app(ResellerDelegationService::class)->assignCustomerToReseller($reseller, $linked);

        $this->postJson('/api/hosting-plans/assign', [
            'customer_id' => $linked->id,
            'plan_id' => $plan->id,
        ], $headers)->assertOk();
        $this->assertDatabaseHas('users', ['id' => $linked->id, 'hosting_plan_id' => $plan->id]);

        $this->postJson('/api/hosting-plans/assign', [
            'customer_id' => $other->id,
            'plan_id' => $plan->id,
        ], $headers)->assertStatus(422)->assertJsonPath('message', 'Customer is not linked to this reseller');
    }

    public function test_change_switches_a_customer_to_another_plan(): void
    {
        $old = HostingPlan::query()->create(['name' => 'Starter', 'max_sites' => 1]);
        $new = HostingPlan::query()->create(['name' => 'Pro', 'max_sites' => 5]);
        $customer = User::factory()->create(['hosting_plan_id' => $old->id])->assignRole('Customer');

        $this->postJson('/api/hosting-plans/change', [
            'customer_id' => $customer->id,
            'plan_id' => $new->id,
        ], $this->adminHeaders)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('quota.plan', 'Pro')
            ->assertJsonPath('quota.limits.max_sites', 5);

        $this->assertDatabaseHas('users', ['id' => $customer->id, 'hosting_plan_id' => $new->id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'hosting_plan_changed']);
    }

    public function test_change_refuses_a_downgrade_below_current_usage(): void
    {
        $small = HostingPlan::query()->create(['name' => 'Small', 'max_sites' => 1]);
        $customer = User::factory()->create()->assignRole('Customer');
        $server = Server::factory()->create(['user_id' => $customer->id]);
        Site::factory()->count(2)->create(['server_id' => $server->id]);

        $this->postJson('/api/hosting-plans/change', [
            'customer_id' => $customer->id,
            'plan_id' => $small->id,
        ], $this->adminHeaders)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Current usage exceeds the new plan: sites (2 > 1).');

        $this->assertDatabaseHas('users', ['id' => $customer->id, 'hosting_plan_id' => null]);
    }

    public function test_change_refuses_an_inactive_plan(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Hidden', 'active' => false]);
        $customer = User::factory()->create()->assignRole('Customer');

        $this->postJson('/api/hosting-plans/change', [
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
        ], $this->adminHeaders)->assertStatus(422)->assertJsonPath('message', 'Plan is not active');
    }

    public function test_change_can_remove_a_plan(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter']);
        $customer = User::factory()->create(['hosting_plan_id' => $plan->id])->assignRole('Customer');

        $this->postJson('/api/hosting-plans/change', [
            'customer_id' => $customer->id,
            'plan_id' => null,
        ], $this->adminHeaders)->assertOk()->assertJsonPath('quota.plan', null);

        $this->assertDatabaseHas('users', ['id' => $customer->id, 'hosting_plan_id' => null]);
    }

    public function test_reseller_can_change_only_linked_customers(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter']);
        $reseller = User::factory()->create()->assignRole('Reseller');
        $headers = ['Authorization' => 'Bearer '.$reseller->createToken('plan-change-reseller')->plainTextToken];
        $linked = User::factory()->create()->assignRole('Customer');
        $other = User::factory()->create()->assignRole('Customer');
        app(ResellerDelegationService::class)->assignCustomerToReseller($reseller, $linked);

        $this->postJson('/api/hosting-plans/change', [
            'customer_id' => $linked->id,
            'plan_id' => $plan->id,
        ], $headers)->assertOk();
        $this->postJson('/api/hosting-plans/change', [
            'customer_id' => $other->id,
            'plan_id' => $plan->id,
        ], $headers)->assertStatus(422)->assertJsonPath('message', 'Customer is not linked to this reseller');
    }

    public function test_customer_role_cannot_use_the_plans_api(): void
    {
        $this->getJson('/api/hosting-plans', $this->customerHeaders)->assertForbidden();
        $this->postJson('/api/hosting-plans', ['name' => 'Free'], $this->customerHeaders)->assertForbidden();
        $this->postJson('/api/hosting-plans/assign', [
            'customer_id' => 1,
            'plan_id' => 1,
        ], $this->customerHeaders)->assertForbidden();
        $this->postJson('/api/hosting-plans/change', [
            'customer_id' => 1,
            'plan_id' => 1,
        ], $this->customerHeaders)->assertForbidden();
    }
}
