<?php

namespace Tests\Feature;

use App\Models\ModuleMarketplace;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiModuleCatalogStatsTest extends TestCase
{
    public function test_returns_public_catalog_stats(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        ModuleMarketplace::query()->create([
            'package_name' => 'stats-app',
            'slug' => 'stats-app',
            'display_name' => 'Stats App',
            'description' => 'Stats app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'category' => 'tools',
            'downloads' => 7,
            'rating' => 4.0,
            'is_active' => true,
        ]);

        $this->getJson('/api/modules/stats', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.active_packages', 1)
            ->assertJsonPath('stats.total_downloads', 7);
    }
}
