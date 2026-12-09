<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteSecuritySectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_section_renders_file_integrity_and_maintenance_cards(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $site = Site::factory()->create();

        $this->actingAs($user)
            ->get(route('site.edit.section', ['site_id' => $site->site_id, 'section' => 'security']))
            ->assertOk()
            ->assertViewHas('site', fn ($value) => $value->is($site))
            ->assertSee('File Integrity')
            ->assertSee('Maintenance page')
            ->assertSee('Maintenance bypass IPs');
    }
}
