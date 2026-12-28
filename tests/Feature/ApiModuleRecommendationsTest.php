<?php

namespace Tests\Feature;

use App\Models\ModuleMarketplace;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiModuleRecommendationsTest extends TestCase
{
    public function test_lists_related_packages(): void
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
            'category' => 'tools',
            'is_active' => true,
        ]);

        ModuleMarketplace::query()->create([
            'package_name' => 'related',
            'slug' => 'related',
            'display_name' => 'Related',
            'description' => 'Related app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'category' => 'tools',
            'is_active' => true,
        ]);

        $this->getJson('/api/modules/recommendations/demo', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('packages.0.slug', 'related');
    }
}
