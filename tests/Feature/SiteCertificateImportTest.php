<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SiteCertificateImportTest extends TestCase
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

    public function test_super_admin_can_import_a_site_certificate(): void
    {
        $site = Site::factory()->create(['domain' => 'import.test']);
        Cache::put('ssl_cert_import.test', ['days_remaining' => 90], 3600);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('installCustomSSL')
            ->with($site->username, 'import.test', 'CERT', 'CHAIN', 'KEY')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ssl/import", [
            'certificate' => 'CERT',
            'chain' => 'CHAIN',
            'private_key' => 'KEY',
        ], $this->headers)->assertOk();

        $this->assertNull(Cache::get('ssl_cert_import.test'));
    }

    public function test_missing_pem_fields_are_rejected(): void
    {
        $site = Site::factory()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('installCustomSSL');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ssl/import", [
            'certificate' => 'CERT',
        ], $this->headers)->assertStatus(422);
    }

    public function test_daemon_failure_returns_an_error(): void
    {
        $site = Site::factory()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('installCustomSSL')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ssl/import", [
            'certificate' => 'CERT',
            'chain' => 'CHAIN',
            'private_key' => 'KEY',
        ], $this->headers)->assertStatus(500)
            ->assertJsonPath('message', 'Could not import the certificate.');
    }

    public function test_unknown_site_returns_not_found(): void
    {
        $this->postJson('/api/sites/missing/ssl/import', [], $this->headers)
            ->assertNotFound();
    }
}
