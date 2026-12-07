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
            ->with($site->username, true, [])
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

    public function test_enabling_maintenance_sends_bypass_ips_to_daemon(): void
    {
        $site = Site::factory()->create([
            'maintenance_mode' => false,
            'maintenance_bypass_ips' => ['203.0.113.10', '2001:0db8::1'],
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMaintenanceMode')
            ->with($site->username, true, ['203.0.113.10', '2001:db8::1'])
            ->willReturn(true);

        $service = new MaintenanceModeService($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertEquals(['203.0.113.10', '2001:db8::1'], $service->bypassIps($site->fresh()));
    }

    public function test_set_bypass_ips_calls_daemon_with_current_state(): void
    {
        $site = Site::factory()->create([
            'maintenance_mode' => true,
            'maintenance_bypass_ips' => [],
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMaintenanceMode')
            ->with($site->username, true, ['203.0.113.10', '2001:db8::1'])
            ->willReturn(true);

        $service = new MaintenanceModeService($daemon);

        $this->assertTrue($service->setBypassIps($site, ['203.0.113.10', '2001:db8::1']));
        $this->assertEquals(['203.0.113.10', '2001:db8::1'], $site->fresh()->maintenance_bypass_ips);
    }

    public function test_invalid_bypass_ip_is_rejected_before_daemon_call(): void
    {
        $site = Site::factory()->create(['maintenance_bypass_ips' => []]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMaintenanceMode');

        $service = new MaintenanceModeService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $service->setBypassIps($site, ['203.0.113.999']);
    }

    public function test_failed_bypass_update_keeps_old_list(): void
    {
        $site = Site::factory()->create(['maintenance_bypass_ips' => ['198.51.100.4']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMaintenanceMode')->willReturn(false);

        $service = new MaintenanceModeService($daemon);

        $this->assertFalse($service->setBypassIps($site, ['203.0.113.10']));
        $this->assertEquals(['198.51.100.4'], $site->fresh()->maintenance_bypass_ips);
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

    public function test_panel_site_bypass_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMaintenanceMode');

        $service = new MaintenanceModeService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->setBypassIps($site, ['203.0.113.10']);
    }
}
