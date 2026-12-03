<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\SiteTransfer;
use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAccess;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\TestCase;

class SiteTransferTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_component_moves_site_to_selected_customer(): void
    {
        $site = Site::factory()->create();
        $oldOwner = User::factory()->create()->assignRole('Customer');
        $newOwner = User::factory()->create()->assignRole('Customer');
        $admin = User::factory()->create()->assignRole('Super Admin');

        UserSiteAccess::create([
            'user_id' => $oldOwner->id,
            'site_id' => $site->id,
            'access_level' => 'full',
            'granted_by' => $admin->id,
            'granted_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(SiteTransfer::class, ['site' => $site])
            ->assertSet('userId', $oldOwner->id)
            ->set('userId', $newOwner->id)
            ->call('transfer')
            ->assertSet('error', false)
            ->assertSee('Site moved to '.$newOwner->name.'.');

        $this->assertDatabaseMissing('user_site_access', [
            'site_id' => $site->id,
            'user_id' => $oldOwner->id,
        ]);
        $this->assertDatabaseHas('user_site_access', [
            'site_id' => $site->id,
            'user_id' => $newOwner->id,
            'granted_by' => $admin->id,
        ]);
    }

    public function test_component_shows_error_when_no_customer_is_picked(): void
    {
        $site = Site::factory()->create();
        $admin = User::factory()->create()->assignRole('Super Admin');

        $this->actingAs($admin);

        Livewire::test(SiteTransfer::class, ['site' => $site])
            ->set('userId', null)
            ->call('transfer')
            ->assertSet('error', true)
            ->assertSee('Pick a customer first.');
    }
}
