<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAccess;
use App\Services\ResellerDelegationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiSiteTransferTest extends TestCase
{
    use RefreshDatabase;

    private array $adminHeaders;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole('Super Admin');
        $this->adminHeaders = ['Authorization' => 'Bearer '.$admin->createToken('transfer-test')->plainTextToken];
    }

    public function test_transfer_moves_full_grant_and_keeps_other_grants(): void
    {
        $site = Site::factory()->create();
        $oldOwner = User::factory()->create()->assignRole('Customer');
        $newOwner = User::factory()->create()->assignRole('Customer');
        $viewer = User::factory()->create()->assignRole('Customer');
        $actor = User::factory()->create()->assignRole('Super Admin');

        UserSiteAccess::create([
            'user_id' => $oldOwner->id,
            'site_id' => $site->id,
            'access_level' => 'full',
            'granted_by' => $actor->id,
            'granted_at' => now(),
        ]);
        UserSiteAccess::create([
            'user_id' => $viewer->id,
            'site_id' => $site->id,
            'access_level' => 'readonly',
            'granted_by' => $actor->id,
            'granted_at' => now(),
        ]);

        $this->postJson("/api/sites/{$site->site_id}/transfer", [
            'customer_id' => $newOwner->id,
        ], $this->adminHeaders)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('previous_owner.email', $oldOwner->email)
            ->assertJsonPath('new_owner.email', $newOwner->email);

        $this->assertDatabaseMissing('user_site_access', [
            'site_id' => $site->id,
            'user_id' => $oldOwner->id,
        ]);
        $this->assertDatabaseHas('user_site_access', [
            'site_id' => $site->id,
            'user_id' => $newOwner->id,
            'access_level' => 'full',
        ]);
        $this->assertDatabaseHas('user_site_access', [
            'site_id' => $site->id,
            'user_id' => $viewer->id,
            'access_level' => 'readonly',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event_type' => 'site.transferred',
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
        ]);
    }

    public function test_transfer_without_current_owner_reports_no_previous_owner(): void
    {
        $site = Site::factory()->create();
        $newOwner = User::factory()->create()->assignRole('Customer');

        $this->postJson("/api/sites/{$site->site_id}/transfer", [
            'customer_id' => $newOwner->id,
        ], $this->adminHeaders)
            ->assertOk()
            ->assertJsonPath('previous_owner', null)
            ->assertJsonPath('new_owner.id', $newOwner->id);
    }

    public function test_transfer_rejects_a_user_who_is_not_a_customer(): void
    {
        $site = Site::factory()->create();
        $reseller = User::factory()->create()->assignRole('Reseller');

        $this->postJson("/api/sites/{$site->site_id}/transfer", [
            'customer_id' => $reseller->id,
        ], $this->adminHeaders)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'The new owner must be a customer.');

        $this->assertDatabaseCount('user_site_access', 0);
    }

    public function test_transfer_rejects_the_current_owner(): void
    {
        $site = Site::factory()->create();
        $owner = User::factory()->create()->assignRole('Customer');

        UserSiteAccess::create([
            'user_id' => $owner->id,
            'site_id' => $site->id,
            'access_level' => 'full',
            'granted_by' => $owner->id,
            'granted_at' => now(),
        ]);

        $this->postJson("/api/sites/{$site->site_id}/transfer", [
            'customer_id' => $owner->id,
        ], $this->adminHeaders)
            ->assertStatus(422)
            ->assertJsonPath('message', 'This customer already owns the site.');
    }

    public function test_transfer_rejects_the_panel_site(): void
    {
        $site = Site::factory()->panel()->create();
        $newOwner = User::factory()->create()->assignRole('Customer');

        $this->postJson("/api/sites/{$site->site_id}/transfer", [
            'customer_id' => $newOwner->id,
        ], $this->adminHeaders)
            ->assertStatus(422)
            ->assertJsonPath('message', 'The panel site cannot be moved.');
    }

    public function test_transfer_requires_a_customer_id(): void
    {
        $site = Site::factory()->create();

        $this->postJson("/api/sites/{$site->site_id}/transfer", [], $this->adminHeaders)
            ->assertStatus(422)
            ->assertJsonValidationErrors('customer_id');
    }

    public function test_reseller_can_transfer_a_linked_site_to_a_linked_customer(): void
    {
        $reseller = User::factory()->create()->assignRole('Reseller');
        $oldOwner = User::factory()->create()->assignRole('Customer');
        $newOwner = User::factory()->create()->assignRole('Customer');
        $server = Server::factory()->create(['user_id' => $oldOwner->id]);
        $site = Site::factory()->forServer($server)->create();
        UserSiteAccess::create([
            'user_id' => $oldOwner->id,
            'site_id' => $site->id,
            'access_level' => 'full',
            'granted_by' => $oldOwner->id,
            'granted_at' => now(),
        ]);

        app(ResellerDelegationService::class)->assignCustomerToReseller($reseller, $oldOwner);
        app(ResellerDelegationService::class)->assignCustomerToReseller($reseller, $newOwner);
        $headers = ['Authorization' => 'Bearer '.$reseller->createToken('transfer-reseller')->plainTextToken];

        $this->postJson("/api/sites/{$site->site_id}/transfer", [
            'customer_id' => $newOwner->id,
        ], $headers)
            ->assertOk()
            ->assertJsonPath('new_owner.id', $newOwner->id);

        $this->assertDatabaseHas('user_site_access', [
            'site_id' => $site->id,
            'user_id' => $newOwner->id,
            'access_level' => 'full',
        ]);
    }

    public function test_reseller_cannot_transfer_an_unlinked_site(): void
    {
        $reseller = User::factory()->create()->assignRole('Reseller');
        $otherCustomer = User::factory()->create()->assignRole('Customer');
        $newOwner = User::factory()->create()->assignRole('Customer');
        $server = Server::factory()->create(['user_id' => $otherCustomer->id]);
        $site = Site::factory()->forServer($server)->create();

        app(ResellerDelegationService::class)->assignCustomerToReseller($reseller, $newOwner);
        $headers = ['Authorization' => 'Bearer '.$reseller->createToken('transfer-reseller')->plainTextToken];

        $this->postJson("/api/sites/{$site->site_id}/transfer", [
            'customer_id' => $newOwner->id,
        ], $headers)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Site or customer is not linked to this reseller');

        $this->assertDatabaseCount('user_site_access', 0);
    }

    public function test_customer_cannot_transfer_a_site(): void
    {
        $customer = User::factory()->create()->assignRole('Customer');
        $site = Site::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$customer->createToken('transfer-customer')->plainTextToken];

        $this->postJson("/api/sites/{$site->site_id}/transfer", [
            'customer_id' => $customer->id,
        ], $headers)->assertForbidden();
    }
}
