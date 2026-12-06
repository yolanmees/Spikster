<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\TopSites;
use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAccess;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardPerRoleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_sees_sites_without_access_badge(): void
    {
        $admin = User::factory()->create()->assignRole('Admin');
        Site::factory()->create(['domain' => 'other.example']);

        $this->actingAs($admin);

        Livewire::test(TopSites::class)
            ->assertSee('other.example')
            ->assertDontSeeHtml('Read only');
    }

    public function test_customer_sees_access_level_for_granted_site(): void
    {
        $customer = User::factory()->create()->assignRole('Customer');
        $admin = User::factory()->create()->assignRole('Admin');
        $site = Site::factory()->create(['domain' => 'granted.example']);

        UserSiteAccess::create([
            'user_id' => $customer->id,
            'site_id' => $site->id,
            'access_level' => 'readonly',
            'granted_by' => $admin->id,
            'granted_at' => now(),
        ]);

        $this->actingAs($customer);

        Livewire::test(TopSites::class)
            ->assertSee('granted.example')
            ->assertSee('Read only');
    }

    public function test_expired_grant_does_not_show_access_level(): void
    {
        $customer = User::factory()->create()->assignRole('Customer');
        $admin = User::factory()->create()->assignRole('Admin');
        $site = Site::factory()->create(['domain' => 'expired.example']);

        UserSiteAccess::create([
            'user_id' => $customer->id,
            'site_id' => $site->id,
            'access_level' => 'readonly',
            'granted_by' => $admin->id,
            'granted_at' => now()->subDay(),
            'expires_at' => now()->subHour(),
        ]);

        $this->actingAs($customer);

        Livewire::test(TopSites::class)
            ->assertSee('expired.example')
            ->assertDontSeeHtml('Read only');
    }
}
