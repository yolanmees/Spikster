<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabasePagePhpMyAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_database_page_shows_phpmyadmin_install_card(): void
    {
        $site = Site::factory()->create();
        $user = User::factory()->create()->assignRole('Super Admin');

        $this->actingAs($user)
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee('phpMyAdmin')
            ->assertSee('Install phpMyAdmin');
    }
}
