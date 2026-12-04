<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\OpcacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpcacheServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabling_opcache_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['opcache_enabled' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setOpcache')
            ->with($site->username, $site->php, true)
            ->willReturn(true);

        $service = new OpcacheService($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertTrue($site->fresh()->opcache_enabled);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['opcache_enabled' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setOpcache')->willReturn(false);

        $service = new OpcacheService($daemon);

        $this->assertFalse($service->set($site, true));
        $this->assertFalse($site->fresh()->opcache_enabled);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['opcache_enabled' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setOpcache')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new OpcacheService($daemon);

        $this->assertFalse($service->set($site, false));
        $this->assertTrue($site->fresh()->opcache_enabled);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create(['opcache_enabled' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setOpcache');

        $service = new OpcacheService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, true);
    }
}
