<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\MaintenanceModeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceModeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabling_maintenance_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['maintenance_mode' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMaintenanceMode')
            ->with($site->username, true)
            ->willReturn(true);

        $service = new MaintenanceModeService($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertTrue($site->fresh()->maintenance_mode);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['maintenance_mode' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMaintenanceMode')->willReturn(false);

        $service = new MaintenanceModeService($daemon);

        $this->assertFalse($service->set($site, true));
        $this->assertFalse($site->fresh()->maintenance_mode);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['maintenance_mode' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMaintenanceMode')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new MaintenanceModeService($daemon);

        $this->assertFalse($service->set($site, false));
        $this->assertTrue($site->fresh()->maintenance_mode);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMaintenanceMode');

        $service = new MaintenanceModeService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, true);
    }
}
