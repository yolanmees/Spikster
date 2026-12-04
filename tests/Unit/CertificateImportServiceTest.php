<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\CertificateImportService;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CertificateImportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_calls_daemon_and_clears_cached_certificate(): void
    {
        $site = Site::factory()->create(['domain' => 'import.test']);
        Cache::put('ssl_cert_import.test', ['days_remaining' => 90], 3600);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('installCustomSSL')
            ->with($site->username, 'import.test', 'CERT', 'CHAIN', 'KEY')
            ->willReturn(true);

        $service = new CertificateImportService($daemon);

        $this->assertTrue($service->import($site, 'CERT', 'CHAIN', 'KEY'));
        $this->assertNull(Cache::get('ssl_cert_import.test'));
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Site certificate imported',
        ]);
    }

    public function test_failed_import_keeps_cached_certificate(): void
    {
        $site = Site::factory()->create(['domain' => 'failed.test']);
        Cache::put('ssl_cert_failed.test', ['days_remaining' => 90], 3600);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('installCustomSSL')->willReturn(false);

        $service = new CertificateImportService($daemon);

        $this->assertFalse($service->import($site, 'CERT', 'CHAIN', 'KEY'));
        $this->assertSame(['days_remaining' => 90], Cache::get('ssl_cert_failed.test'));
    }

    public function test_daemon_exception_is_handled(): void
    {
        $site = Site::factory()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('installCustomSSL')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new CertificateImportService($daemon);

        $this->assertFalse($service->import($site, 'CERT', 'CHAIN', 'KEY'));
    }

    public function test_panel_certificate_cannot_be_imported(): void
    {
        $site = Site::factory()->panel()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('installCustomSSL');

        $service = new CertificateImportService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->import($site, 'CERT', 'CHAIN', 'KEY');
    }
}
