<?php

namespace Tests\Feature;

use App\Models\ModuleMarketplace;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiModuleChangelogTest extends TestCase
{
    public function test_lists_recent_releases(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);

        $this->getJson('/api/modules/changelog', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('releases.0.package_name', 'demo');
    }
}
