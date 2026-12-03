<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAccess;
use App\Services\SiteTransferService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class SiteTransferServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_transfer_moves_full_access_to_new_customer(): void
    {
        $site = Site::factory()->create();
        $oldOwner = User::factory()->create()->assignRole('Customer');
        $newOwner = User::factory()->create()->assignRole('Customer');
        $actor = User::factory()->create()->assignRole('Super Admin');
        $viewer = User::factory()->create()->assignRole('Customer');

        UserSiteAccess::create([
            'user_id' => $oldOwner->id,
            'site_id' => $site->id,
            'access_level' => 'full',
            'granted_by' => $actor->id,
            'granted_at' => now()->subDay(),
        ]);
        UserSiteAccess::create([
            'user_id' => $viewer->id,
            'site_id' => $site->id,
            'access_level' => 'readonly',
            'granted_by' => $actor->id,
            'granted_at' => now()->subDay(),
        ]);

        $previous = (new SiteTransferService)->transfer($site, $newOwner, $actor);

        $this->assertTrue($previous->is($oldOwner));
        $this->assertDatabaseMissing('user_site_access', [
            'site_id' => $site->id,
            'user_id' => $oldOwner->id,
        ]);
        $this->assertDatabaseHas('user_site_access', [
            'site_id' => $site->id,
            'user_id' => $viewer->id,
            'access_level' => 'readonly',
        ]);
        $this->assertDatabaseHas('user_site_access', [
            'site_id' => $site->id,
            'user_id' => $newOwner->id,
            'access_level' => 'full',
            'granted_by' => $actor->id,
        ]);
        $this->assertTrue((new SiteTransferService)->ownerOf($site)->is($newOwner));
        $this->assertDatabaseHas('audit_logs', [
            'event_type' => 'site.transferred',
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
        ]);
    }

    public function test_transfer_rejects_same_owner(): void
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

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('already owns');

        (new SiteTransferService)->transfer($site, $owner);
    }

    public function test_transfer_rejects_non_customer(): void
    {
        $site = Site::factory()->create();
        $admin = User::factory()->create()->assignRole('Super Admin');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a customer');

        (new SiteTransferService)->transfer($site, $admin);
    }

    public function test_transfer_rejects_panel_site(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $customer = User::factory()->create()->assignRole('Customer');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('panel site');

        (new SiteTransferService)->transfer($site, $customer);
    }

    public function test_owner_of_ignores_expired_grants(): void
    {
        $site = Site::factory()->create();
        $owner = User::factory()->create()->assignRole('Customer');
        $actor = User::factory()->create()->assignRole('Super Admin');

        UserSiteAccess::create([
            'user_id' => $owner->id,
            'site_id' => $site->id,
            'access_level' => 'full',
            'granted_by' => $actor->id,
            'granted_at' => now()->subWeek(),
            'expires_at' => now()->subDay(),
        ]);

        $this->assertNull((new SiteTransferService)->ownerOf($site));
    }
}
