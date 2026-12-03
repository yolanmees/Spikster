<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\TlsVersionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TlsVersionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_setting_tls_version_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['min_tls_version' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMinTlsVersion')
            ->with($site->username, '1.3')
            ->willReturn(true);

        $service = new TlsVersionService($daemon);

        $this->assertTrue($service->set($site, '1.3'));
        $this->assertSame('1.3', $site->fresh()->min_tls_version);
    }

    public function test_null_resets_to_default(): void
    {
        $site = Site::factory()->create(['min_tls_version' => '1.2']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMinTlsVersion')
            ->with($site->username, null)
            ->willReturn(true);

        $service = new TlsVersionService($daemon);

        $this->assertTrue($service->set($site, null));
        $this->assertNull($site->fresh()->min_tls_version);
    }

    public function test_unsupported_version_is_rejected(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMinTlsVersion');

        $service = new TlsVersionService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $service->set($site, '1.1');
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['min_tls_version' => '1.2']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMinTlsVersion')->willReturn(false);

        $service = new TlsVersionService($daemon);

        $this->assertFalse($service->set($site, '1.3'));
        $this->assertSame('1.2', $site->fresh()->min_tls_version);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['min_tls_version' => '1.3']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMinTlsVersion')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new TlsVersionService($daemon);

        $this->assertFalse($service->set($site, null));
        $this->assertSame('1.3', $site->fresh()->min_tls_version);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMinTlsVersion');

        $service = new TlsVersionService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, '1.2');
    }
}
