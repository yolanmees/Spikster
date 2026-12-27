<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiModuleOutdatedTest extends TestCase
{
    public function test_lists_outdated_modules(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        Module::create([
            'name' => 'Demo',
            'alias' => 'demo',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '2.0.0',
            'is_active' => true,
        ]);

        $this->getJson('/api/modules/outdated', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('outdated.0.alias', 'demo');
    }
}
