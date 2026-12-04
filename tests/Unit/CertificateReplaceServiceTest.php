<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\CertificateReplaceService;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CertificateReplaceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_replace_calls_daemon_and_clears_cached_certificate(): void
    {
        $site = Site::factory()->create(['domain' => 'replace.test']);
        Cache::put('ssl_cert_replace.test', ['days_remaining' => 90], 3600);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('replaceSSL')
            ->with($site->username, 'replace.test')
            ->willReturn(true);

        $service = new CertificateReplaceService($daemon);

        $this->assertTrue($service->replace($site));
        $this->assertNull(Cache::get('ssl_cert_replace.test'));
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Site certificate replaced',
        ]);
    }

    public function test_failed_replace_keeps_cached_certificate(): void
    {
        $site = Site::factory()->create(['domain' => 'failed.test']);
        Cache::put('ssl_cert_failed.test', ['days_remaining' => 90], 3600);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('replaceSSL')->willReturn(false);

        $service = new CertificateReplaceService($daemon);

        $this->assertFalse($service->replace($site));
        $this->assertSame(['days_remaining' => 90], Cache::get('ssl_cert_failed.test'));
    }

    public function test_daemon_exception_is_handled(): void
    {
        $site = Site::factory()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('replaceSSL')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new CertificateReplaceService($daemon);

        $this->assertFalse($service->replace($site));
    }

    public function test_panel_certificate_cannot_be_replaced(): void
    {
        $site = Site::factory()->panel()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('replaceSSL');

        $service = new CertificateReplaceService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->replace($site);
    }
}
