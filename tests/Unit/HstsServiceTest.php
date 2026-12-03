<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\HstsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HstsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabling_hsts_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['hsts' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHsts')
            ->with($site->username, true)
            ->willReturn(true);

        $service = new HstsService($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertTrue($site->fresh()->hsts);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['hsts' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHsts')->willReturn(false);

        $service = new HstsService($daemon);

        $this->assertFalse($service->set($site, true));
        $this->assertFalse($site->fresh()->hsts);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['hsts' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHsts')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new HstsService($daemon);

        $this->assertFalse($service->set($site, false));
        $this->assertTrue($site->fresh()->hsts);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHsts');

        $service = new HstsService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, true);
    }
}
