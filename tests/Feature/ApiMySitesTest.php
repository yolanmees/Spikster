<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAccess;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiMySitesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_lists_active_sites_of_signed_in_user(): void
    {
        $user = User::factory()->create()->assignRole('Customer');
        $other = User::factory()->create()->assignRole('Customer');
        $first = Site::factory()->create(['domain' => 'first.example']);
        $second = Site::factory()->create(['domain' => 'second.example']);
        $expired = Site::factory()->create(['domain' => 'expired.example']);
        $panel = Site::factory()->panel()->create(['domain' => 'panel.example']);

        UserSiteAccess::create([
            'user_id' => $user->id,
            'site_id' => $first->id,
            'access_level' => 'full',
            'granted_by' => $user->id,
            'granted_at' => now()->subDay(),
        ]);
        UserSiteAccess::create([
            'user_id' => $user->id,
            'site_id' => $second->id,
            'access_level' => 'limited',
            'granted_by' => $user->id,
            'granted_at' => now(),
        ]);
        UserSiteAccess::create([
            'user_id' => $user->id,
            'site_id' => $expired->id,
            'access_level' => 'full',
            'granted_by' => $user->id,
            'granted_at' => now()->subDays(3),
            'expires_at' => now()->subDay(),
        ]);
        UserSiteAccess::create([
            'user_id' => $user->id,
            'site_id' => $panel->id,
            'access_level' => 'full',
            'granted_by' => $user->id,
            'granted_at' => now(),
        ]);
        UserSiteAccess::create([
            'user_id' => $other->id,
            'site_id' => $first->id,
            'access_level' => 'full',
            'granted_by' => $other->id,
            'granted_at' => now(),
        ]);

        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->getJson('/api/me/sites', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'sites')
            ->assertJsonPath('sites.0.site_id', $first->site_id)
            ->assertJsonPath('sites.0.access_level', 'full')
            ->assertJsonPath('sites.1.site_id', $second->site_id)
            ->assertJsonPath('sites.1.access_level', 'limited')
            ->assertJsonMissing(['domain' => 'expired.example'])
            ->assertJsonMissing(['domain' => 'panel.example']);
    }

    public function test_returns_empty_list_for_user_without_grants(): void
    {
        $user = User::factory()->create()->assignRole('Customer');
        Site::factory()->create(['domain' => 'other.example']);

        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->getJson('/api/me/sites', $headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'sites');
    }

    public function test_requires_api_authentication(): void
    {
        $this->getJson('/api/me/sites')->assertUnauthorized();
    }

    public function test_swagger_spec_lists_my_sites_path(): void
    {
        $spec = json_decode((string) file_get_contents(base_path('storage/api-docs/swagger.json')), true);

        $this->assertArrayHasKey('/me/sites', $spec['paths']);
        $this->assertArrayHasKey('get', $spec['paths']['/me/sites']);
    }
}
