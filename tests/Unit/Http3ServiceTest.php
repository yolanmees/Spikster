<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\Http3Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Http3ServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabling_http3_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['http3' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttp3')
            ->with($site->username, false)
            ->willReturn(true);

        $service = new Http3Service($daemon);

        $this->assertTrue($service->set($site, false));
        $this->assertFalse($site->fresh()->http3);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Site HTTP/3 disabled',
        ]);
    }

    public function test_enabling_http3_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['http3' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttp3')
            ->with($site->username, true)
            ->willReturn(true);

        $service = new Http3Service($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertTrue($site->fresh()->http3);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['http3' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttp3')->willReturn(false);

        $service = new Http3Service($daemon);

        $this->assertFalse($service->set($site, false));
        $this->assertTrue($site->fresh()->http3);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['http3' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttp3')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new Http3Service($daemon);

        $this->assertFalse($service->set($site, true));
        $this->assertFalse($site->fresh()->http3);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHttp3');

        $service = new Http3Service($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, false);
    }
}
