<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\RoleSummary;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAccess;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardRoleSummaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_sees_all_counts_and_links(): void
    {
        $admin = User::factory()->create()->assignRole('Admin');
        Site::factory()->count(3)->create();
        Server::factory()->count(2)->create();
        CustomerFactoryHelper::createCustomer($this);

        $this->actingAs($admin);

        Livewire::test(RoleSummary::class)
            ->assertSee('Admin dashboard')
            ->assertSee('Sites')
            ->assertSee('Customers')
            ->assertSee('Servers');
    }

    public function test_role_lookup_works_when_sanctum_is_the_default_guard(): void
    {
        $admin = User::factory()->create()->assignRole('Admin');
        $customer = User::factory()->create()->assignRole('Customer');

        Auth::shouldUse('sanctum');

        $this->assertSame(1, User::role('Customer')->count());
        $this->assertTrue($admin->hasRole('Admin'));
        $this->assertTrue($customer->hasRole('Customer'));

        $this->actingAs($admin);

        Livewire::test(RoleSummary::class)
            ->assertSee('Admin dashboard')
            ->assertSee('Customers');
    }

    public function test_customer_only_sees_granted_sites(): void
    {
        $customer = User::factory()->create()->assignRole('Customer');
        $admin = User::factory()->create()->assignRole('Admin');
        $granted = Site::factory()->create(['domain' => 'granted.example']);
        Site::factory()->create(['domain' => 'hidden.example']);

        UserSiteAccess::create([
            'user_id' => $customer->id,
            'site_id' => $granted->id,
            'access_level' => 'readonly',
            'granted_by' => $admin->id,
            'granted_at' => now(),
        ]);

        $this->actingAs($customer);

        Livewire::test(RoleSummary::class)
            ->assertSee('Customer dashboard')
            ->assertSeeHtml('<strong class="ml-1 text-zinc-900 dark:text-white">1</strong>')
            ->assertDontSee('Customers');
    }

    public function test_customer_has_no_server_or_settings_links(): void
    {
        $customer = User::factory()->create()->assignRole('Customer');

        $this->actingAs($customer);

        Livewire::test(RoleSummary::class)
            ->assertDontSeeHtml('href="'.route('server.list').'"')
            ->assertDontSeeHtml('href="'.route('settings.general').'"');
    }
}

/** Small helper to keep the admin test readable. */
class CustomerFactoryHelper
{
    public static function createCustomer(TestCase $test): User
    {
        return User::factory()->create()->assignRole('Customer');
    }
}
