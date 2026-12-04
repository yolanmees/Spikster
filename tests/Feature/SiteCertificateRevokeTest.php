<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SiteCertificateRevokeTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_super_admin_can_revoke_a_site_certificate(): void
    {
        $site = Site::factory()->create(['domain' => 'revoke.test']);
        Cache::put('ssl_cert_revoke.test', ['days_remaining' => 90], 3600);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('revokeSSL')
            ->with($site->username, 'revoke.test')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ssl/revoke", [], $this->headers)
            ->assertOk();

        $this->assertNull(Cache::get('ssl_cert_revoke.test'));
    }

    public function test_daemon_failure_returns_an_error(): void
    {
        $site = Site::factory()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('revokeSSL')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ssl/revoke", [], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('message', 'Could not revoke the certificate.');
    }

    public function test_unknown_site_returns_not_found(): void
    {
        $this->postJson('/api/sites/missing/ssl/revoke', [], $this->headers)
            ->assertNotFound();
    }
}
