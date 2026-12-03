<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\ProxyHeadersService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProxyHeadersServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabling_proxy_headers_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['proxy_headers' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setProxyHeaders')
            ->with($site->username, true)
            ->willReturn(true);

        $service = new ProxyHeadersService($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertTrue($site->fresh()->proxy_headers);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Site proxy headers enabled',
        ]);
    }

    public function test_disabling_proxy_headers_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['proxy_headers' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setProxyHeaders')
            ->with($site->username, false)
            ->willReturn(true);

        $service = new ProxyHeadersService($daemon);

        $this->assertTrue($service->set($site, false));
        $this->assertFalse($site->fresh()->proxy_headers);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['proxy_headers' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setProxyHeaders')->willReturn(false);

        $service = new ProxyHeadersService($daemon);

        $this->assertFalse($service->set($site, false));
        $this->assertTrue($site->fresh()->proxy_headers);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['proxy_headers' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setProxyHeaders')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new ProxyHeadersService($daemon);

        $this->assertFalse($service->set($site, true));
        $this->assertFalse($site->fresh()->proxy_headers);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setProxyHeaders');

        $service = new ProxyHeadersService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, true);
    }
}
