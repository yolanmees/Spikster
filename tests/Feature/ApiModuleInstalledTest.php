<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiModuleInstalledTest extends TestCase
{
    public function test_lists_installed_modules(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        Module::create([
            'name' => 'Demo',
            'alias' => 'demo',
            'version' => '1.0.0',
            'is_installed' => true,
            'is_active' => true,
        ]);

        $this->getJson('/api/modules/installed', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('modules.0.alias', 'demo');
    }
}
