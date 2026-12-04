<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Settings\AuditTrailViewer;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\TestCase;

class AuditTrailExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_viewer_offers_export_to_users_with_the_permission(): void
    {
        $admin = User::factory()->create()->assignRole('Super Admin');

        Livewire::actingAs($admin)
            ->test(AuditTrailViewer::class)
            ->assertSee('Export CSV')
            ->assertSee(route('settings.audit.export'), false);
    }

    public function test_viewer_hides_export_from_users_without_the_permission(): void
    {
        $customer = User::factory()->create()->assignRole('Customer');

        Livewire::actingAs($customer)
            ->test(AuditTrailViewer::class)
            ->assertDontSee('Export CSV');
    }
}
