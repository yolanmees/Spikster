<?php

namespace Tests\Feature;

use App\Models\ModuleMarketplace;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiModuleSearchTest extends TestCase
{
    public function test_searches_catalog(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        ModuleMarketplace::query()->create([
            'package_name' => 'demo-search',
            'slug' => 'demo-search',
            'display_name' => 'Demo Search',
            'description' => 'A searchable demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'category' => 'tools',
            'is_active' => true,
        ]);

        $this->getJson('/api/modules/search?term=searchable', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('packages.0.slug', 'demo-search');
    }
}
