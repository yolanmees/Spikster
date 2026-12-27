<?php

namespace Tests\Feature;

use App\Models\ModuleMarketplace;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiModuleCompatibilityCheckTest extends TestCase
{
    public function test_runs_compatibility_checks(): void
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
            'license_type' => 'free',
            'is_active' => true,
        ]);

        $this->getJson('/api/modules/compatibility-check/demo', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('package', 'demo');
    }
}
