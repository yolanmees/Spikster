<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiModuleManifestTest extends TestCase
{
    public function test_validates_a_manifest(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->postJson('/api/modules/validate-manifest', [
            'manifest' => [
                'package_name' => 'demo',
                'display_name' => 'Demo',
                'version' => '1.0.0',
                'author' => 'Spikster',
            ],
        ], $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('valid', true);

        $this->postJson('/api/modules/validate-manifest', [
            'manifest' => [],
        ], $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('valid', false);
    }
}
