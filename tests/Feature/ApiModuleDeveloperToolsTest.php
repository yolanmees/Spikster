<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiModuleDeveloperToolsTest extends TestCase
{
    public function test_lists_developer_tools(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->getJson('/api/modules/developer-tools', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['module:doctor']);
    }
}
