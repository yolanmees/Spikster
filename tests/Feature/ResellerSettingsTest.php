<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResellerSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_settings_page_shows_the_reseller_card(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');

        $this->actingAs($user)
            ->get(route('settings.section', ['section' => 'users']))
            ->assertOk()
            ->assertSee('Reseller customers');
    }

    public function test_users_settings_page_is_closed_for_users_without_user_view(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Customer');

        $this->actingAs($user)
            ->get(route('settings.section', ['section' => 'users']))
            ->assertForbidden();
    }
}
