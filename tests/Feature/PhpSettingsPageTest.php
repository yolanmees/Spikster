<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhpSettingsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_configuration_page_shows_the_opcache_card(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $site = Site::factory()->create(['opcache_enabled' => true]);

        $this->actingAs($user)
            ->get(route('site.edit.section', ['site_id' => $site->site_id, 'section' => 'configuration']))
            ->assertOk()
            ->assertSee('Speed up this site by caching compiled PHP code')
            ->assertSee('OPcache');
    }

    public function test_configuration_page_shows_the_php_fpm_restart_card(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $site = Site::factory()->create(['php' => '8.4']);

        $this->actingAs($user)
            ->get(route('site.edit.section', ['site_id' => $site->site_id, 'section' => 'configuration']))
            ->assertOk()
            ->assertSee('Restart PHP FPM')
            ->assertSee('Reload the PHP 8.4 pool that serves this site.');
    }

    public function test_configuration_page_shows_the_php_settings_card(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $site = Site::factory()->create(['php_memory_limit' => '512M']);

        $this->actingAs($user)
            ->get(route('site.edit.section', ['site_id' => $site->site_id, 'section' => 'configuration']))
            ->assertOk()
            ->assertSee('PHP FPM limits')
            ->assertSee('512M');
    }
}
