<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SiteCertificateReplaceTest extends TestCase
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

    public function test_super_admin_can_replace_a_site_certificate(): void
    {
        $site = Site::factory()->create(['domain' => 'replace.test']);
        Cache::put('ssl_cert_replace.test', ['days_remaining' => 90], 3600);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('replaceSSL')
            ->with($site->username, 'replace.test')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ssl/replace", [], $this->headers)
            ->assertOk();

        $this->assertNull(Cache::get('ssl_cert_replace.test'));
    }

    public function test_daemon_failure_returns_an_error(): void
    {
        $site = Site::factory()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('replaceSSL')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ssl/replace", [], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('message', 'Could not replace the certificate.');
    }

    public function test_unknown_site_returns_not_found(): void
    {
        $this->postJson('/api/sites/missing/ssl/replace', [], $this->headers)
            ->assertNotFound();
    }
}
