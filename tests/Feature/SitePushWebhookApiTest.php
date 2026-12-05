<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\SitePushWebhook;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitePushWebhookApiTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_store_creates_a_webhook_with_a_secret_and_url(): void
    {
        $site = Site::factory()->withRepository()->create();

        $this->postJson("/api/sites/{$site->site_id}/push-webhook", ['branch' => 'develop'], $this->headers)
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('branch', 'develop')
            ->assertJsonPath('url', url('/api/webhooks/github/push/'.$site->site_id))
            ->assertJsonStructure(['secret']);

        $config = $site->refresh()->pushWebhook;
        $this->assertNotNull($config);
        $this->assertSame('develop', $config->branch);
        $this->assertTrue($config->is_active);
    }

    public function test_show_does_not_expose_the_secret(): void
    {
        $site = Site::factory()->withRepository()->create();
        SitePushWebhook::create([
            'site_id' => $site->site_id,
            'secret' => 'secret-value',
            'branch' => 'main',
            'is_active' => true,
        ]);

        $response = $this->getJson("/api/sites/{$site->site_id}/push-webhook", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('branch', 'main');

        $this->assertArrayNotHasKey('secret', $response->json());
    }

    public function test_update_can_change_branch_and_rotate_the_secret(): void
    {
        $site = Site::factory()->withRepository()->create();
        $config = SitePushWebhook::create([
            'site_id' => $site->site_id,
            'secret' => 'old-secret',
            'branch' => 'main',
            'is_active' => true,
        ]);

        $this->patchJson("/api/sites/{$site->site_id}/push-webhook", [
            'branch' => 'release',
            'is_active' => false,
            'rotate_secret' => true,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['secret']);

        $config->refresh();
        $this->assertSame('release', $config->branch);
        $this->assertFalse($config->is_active);
        $this->assertNotSame('old-secret', $config->secret);
    }

    public function test_destroy_removes_the_webhook(): void
    {
        $site = Site::factory()->withRepository()->create();
        SitePushWebhook::create([
            'site_id' => $site->site_id,
            'secret' => 'secret-value',
            'branch' => 'main',
            'is_active' => true,
        ]);

        $this->deleteJson("/api/sites/{$site->site_id}/push-webhook", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('site_push_webhooks', ['site_id' => $site->site_id]);
    }

    public function test_endpoints_require_authentication(): void
    {
        $site = Site::factory()->withRepository()->create();

        $this->getJson("/api/sites/{$site->site_id}/push-webhook")->assertUnauthorized();
        $this->postJson("/api/sites/{$site->site_id}/push-webhook")->assertUnauthorized();
        $this->patchJson("/api/sites/{$site->site_id}/push-webhook")->assertUnauthorized();
        $this->deleteJson("/api/sites/{$site->site_id}/push-webhook")->assertUnauthorized();
    }
}
