<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnvVariablesPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_configuration_page_shows_the_environment_variables_card(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $site = Site::factory()->create();

        $this->actingAs($user)
            ->get(route('site.edit.section', ['site_id' => $site->site_id, 'section' => 'configuration']))
            ->assertOk()
            ->assertSee('Environment variables')
            ->assertSee('Values are encrypted in the database.')
            ->assertSee('Add variable');
    }
}
