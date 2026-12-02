<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\HttpsRedirectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HttpsRedirectServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabling_redirect_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['https_redirect' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttpsRedirect')
            ->with($site->username, true)
            ->willReturn(true);

        $service = new HttpsRedirectService($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertTrue($site->fresh()->https_redirect);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['https_redirect' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttpsRedirect')->willReturn(false);

        $service = new HttpsRedirectService($daemon);

        $this->assertFalse($service->set($site, true));
        $this->assertFalse($site->fresh()->https_redirect);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['https_redirect' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttpsRedirect')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new HttpsRedirectService($daemon);

        $this->assertFalse($service->set($site, false));
        $this->assertTrue($site->fresh()->https_redirect);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHttpsRedirect');

        $service = new HttpsRedirectService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, true);
    }
}
