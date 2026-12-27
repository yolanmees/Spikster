<?php

namespace Tests\Feature;

use App\Models\ModuleMarketplace;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiModuleCompareTest extends TestCase
{
    public function test_compares_packages(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        ModuleMarketplace::query()->create([
            'package_name' => 'alpha',
            'slug' => 'alpha',
            'display_name' => 'Alpha',
            'description' => 'Alpha app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'is_active' => true,
        ]);

        $this->getJson('/api/modules/compare?packages=alpha', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('packages.0.package_name', 'alpha');
    }
}
