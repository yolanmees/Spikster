<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ResellerDelegationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResellerDelegationApiTest extends TestCase
{
    use RefreshDatabase;

    private array $adminHeaders;

    private array $customerHeaders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create()->assignRole('Super Admin');
        $this->adminHeaders = ['Authorization' => 'Bearer '.$admin->createToken('reseller-test')->plainTextToken];

        $customer = User::factory()->create()->assignRole('Customer');
        $this->customerHeaders = ['Authorization' => 'Bearer '.$customer->createToken('reseller-customer-test')->plainTextToken];
    }

    public function test_index_lists_resellers_customers_and_assignments(): void
    {
        $reseller = User::factory()->create(['name' => 'Reseller One'])->assignRole('Reseller');
        $customer = User::factory()->create(['name' => 'Customer One'])->assignRole('Customer');
        app(ResellerDelegationService::class)->assignCustomerToReseller($reseller, $customer);

        $this->getJson('/api/resellers', $this->adminHeaders)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['name' => 'Reseller One'])
            ->assertJsonFragment(['name' => 'Customer One'])
            ->assertJsonPath('customers_by_reseller.'.$reseller->id.'.0', $customer->id);
    }

    public function test_assign_links_a_customer_to_a_reseller(): void
    {
        $reseller = User::factory()->create()->assignRole('Reseller');
        $customer = User::factory()->create()->assignRole('Customer');

        $this->postJson('/api/resellers/assign', [
            'reseller_id' => $reseller->id,
            'customer_id' => $customer->id,
        ], $this->adminHeaders)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('reseller_customer', [
            'reseller_id' => $reseller->id,
            'customer_id' => $customer->id,
        ]);
    }

    public function test_assign_rejects_a_user_without_the_reseller_role(): void
    {
        $notReseller = User::factory()->create()->assignRole('Customer');
        $customer = User::factory()->create()->assignRole('Customer');

        $this->postJson('/api/resellers/assign', [
            'reseller_id' => $notReseller->id,
            'customer_id' => $customer->id,
        ], $this->adminHeaders)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('reseller_customer', 0);
    }

    public function test_remove_deletes_the_assignment(): void
    {
        $reseller = User::factory()->create()->assignRole('Reseller');
        $customer = User::factory()->create()->assignRole('Customer');
        app(ResellerDelegationService::class)->assignCustomerToReseller($reseller, $customer);

        $this->postJson('/api/resellers/remove', [
            'reseller_id' => $reseller->id,
            'customer_id' => $customer->id,
        ], $this->adminHeaders)
            ->assertOk()
            ->assertJsonPath('message', 'Customer removed from reseller');

        $this->assertDatabaseMissing('reseller_customer', [
            'reseller_id' => $reseller->id,
            'customer_id' => $customer->id,
        ]);
    }

    public function test_stats_return_the_customer_count_for_a_reseller(): void
    {
        $reseller = User::factory()->create()->assignRole('Reseller');
        $customer = User::factory()->create()->assignRole('Customer');
        app(ResellerDelegationService::class)->assignCustomerToReseller($reseller, $customer);

        $this->getJson("/api/resellers/{$reseller->id}/stats", $this->adminHeaders)
            ->assertOk()
            ->assertJsonPath('stats.customer_count', 1)
            ->assertJsonPath('stats.customers.0.id', $customer->id)
            ->assertJsonPath('stats.total_servers', 0)
            ->assertJsonPath('stats.total_sites', 0);
    }

    public function test_stats_reject_a_user_who_is_not_a_reseller(): void
    {
        $customer = User::factory()->create()->assignRole('Customer');

        $this->getJson("/api/resellers/{$customer->id}/stats", $this->adminHeaders)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_missing_customer_id_fails_validation(): void
    {
        $reseller = User::factory()->create()->assignRole('Reseller');

        $this->postJson('/api/resellers/assign', ['reseller_id' => $reseller->id], $this->adminHeaders)
            ->assertStatus(422)
            ->assertJsonValidationErrors('customer_id');
    }

    public function test_customer_role_cannot_use_the_reseller_api(): void
    {
        $reseller = User::factory()->create()->assignRole('Reseller');
        $customer = User::factory()->create()->assignRole('Customer');

        $this->getJson('/api/resellers', $this->customerHeaders)->assertForbidden();
        $this->postJson('/api/resellers/assign', [
            'reseller_id' => $reseller->id,
            'customer_id' => $customer->id,
        ], $this->customerHeaders)->assertForbidden();
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/resellers')->assertUnauthorized();
        $this->postJson('/api/resellers/assign', [])->assertUnauthorized();
    }
}
