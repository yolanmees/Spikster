<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\CertificateRevokeService;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CertificateRevokeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_revoke_calls_daemon_and_clears_cached_certificate(): void
    {
        $site = Site::factory()->create(['domain' => 'revoke.test']);
        Cache::put('ssl_cert_revoke.test', ['days_remaining' => 90], 3600);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('revokeSSL')
            ->with($site->username, 'revoke.test')
            ->willReturn(true);

        $service = new CertificateRevokeService($daemon);

        $this->assertTrue($service->revoke($site));
        $this->assertNull(Cache::get('ssl_cert_revoke.test'));
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Site certificate revoked and reissued',
        ]);
    }

    public function test_failed_revoke_keeps_cached_certificate(): void
    {
        $site = Site::factory()->create(['domain' => 'failed.test']);
        Cache::put('ssl_cert_failed.test', ['days_remaining' => 90], 3600);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('revokeSSL')->willReturn(false);

        $service = new CertificateRevokeService($daemon);

        $this->assertFalse($service->revoke($site));
        $this->assertSame(['days_remaining' => 90], Cache::get('ssl_cert_failed.test'));
    }

    public function test_daemon_exception_is_handled(): void
    {
        $site = Site::factory()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('revokeSSL')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new CertificateRevokeService($daemon);

        $this->assertFalse($service->revoke($site));
    }

    public function test_panel_certificate_cannot_be_revoked(): void
    {
        $site = Site::factory()->panel()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('revokeSSL');

        $service = new CertificateRevokeService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->revoke($site);
    }
}
