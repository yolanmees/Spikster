<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\SuspensionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuspensionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspending_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['suspended' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSuspended')
            ->with($site->username, true)
            ->willReturn(true);

        $service = new SuspensionService($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertTrue($site->fresh()->suspended);
    }

    public function test_reactivating_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['suspended' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSuspended')
            ->with($site->username, false)
            ->willReturn(true);

        $service = new SuspensionService($daemon);

        $this->assertTrue($service->set($site, false));
        $this->assertFalse($site->fresh()->suspended);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['suspended' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setSuspended')->willReturn(false);

        $service = new SuspensionService($daemon);

        $this->assertFalse($service->set($site, true));
        $this->assertFalse($site->fresh()->suspended);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['suspended' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setSuspended')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new SuspensionService($daemon);

        $this->assertFalse($service->set($site, false));
        $this->assertTrue($site->fresh()->suspended);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setSuspended');

        $service = new SuspensionService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, true);
    }
}
