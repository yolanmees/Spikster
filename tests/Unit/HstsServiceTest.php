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
            ->with($site->username, true, HstsService::DEFAULT_MAX_AGE)
            ->willReturn(true);

        $service = new HstsService($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertTrue($site->fresh()->hsts);
    }

    public function test_enabling_hsts_keeps_a_saved_max_age(): void
    {
        $site = Site::factory()->create(['hsts' => false, 'hsts_max_age' => 600]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHsts')
            ->with($site->username, true, 600)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $service = new HstsService($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertSame(600, $site->fresh()->hsts_max_age);
    }

    public function test_max_age_is_saved_and_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['hsts' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHsts')
            ->with($site->username, true, 1200)
            ->willReturn(true);

        $service = new HstsService($daemon);

        $this->assertTrue($service->setMaxAge($site, 1200));
        $this->assertSame(1200, $site->fresh()->hsts_max_age);
        $this->assertTrue($site->fresh()->hsts);
    }

    public function test_daemon_failure_keeps_old_max_age(): void
    {
        $site = Site::factory()->create(['hsts' => true, 'hsts_max_age' => 600]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHsts')->willReturn(false);

        $service = new HstsService($daemon);

        $this->assertFalse($service->setMaxAge($site, 1200));
        $this->assertSame(600, $site->fresh()->hsts_max_age);
    }

    public function test_out_of_range_max_age_is_rejected(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHsts');

        $service = new HstsService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $service->setMaxAge($site, HstsService::MAX_MAX_AGE + 1);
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

    public function test_panel_site_max_age_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHsts');

        $service = new HstsService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->setMaxAge($site, 600);
    }
}
