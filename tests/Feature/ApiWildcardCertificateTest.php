<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiWildcardCertificateTest extends TestCase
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

        config()->set('services.cloudflare.api_token', 'abcdefghijklmnopqrstuvwxyz0123456789');
    }

    public function test_super_admin_can_issue_a_wildcard_certificate(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test', 'username' => 'webuser']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('issueWildcardSSL')
            ->with('webuser', 'example.test', 'abcdefghijklmnopqrstuvwxyz0123456789')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ssl/wildcard", [
            'domain' => 'example.test',
        ], $this->headers)->assertOk()->assertJsonPath('message', 'Wildcard certificate issued.');
    }

    public function test_unknown_site_returns_not_found(): void
    {
        $this->postJson('/api/sites/missing/ssl/wildcard', [
            'domain' => 'example.test',
        ], $this->headers)->assertNotFound();
    }

    public function test_invalid_domain_is_rejected_without_a_daemon_call(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('issueWildcardSSL');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ssl/wildcard", [
            'domain' => '*.example.test',
        ], $this->headers)->assertStatus(422);
    }

    public function test_daemon_failure_returns_an_error(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('issueWildcardSSL')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ssl/wildcard", [
            'domain' => 'example.test',
        ], $this->headers)->assertStatus(500)
            ->assertJsonPath('message', 'Could not issue the wildcard certificate.');
    }

    public function test_unauthenticated_request_is_denied(): void
    {
        $site = Site::factory()->create();

        $this->postJson("/api/sites/{$site->site_id}/ssl/wildcard", [
            'domain' => 'example.test',
        ])->assertUnauthorized();
    }
}
