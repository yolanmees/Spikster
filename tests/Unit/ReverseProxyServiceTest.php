<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\ReverseProxyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReverseProxyServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_target_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setReverseProxy')
            ->with($site->username, 'http://127.0.0.1:3000')
            ->willReturn(true);

        $service = new ReverseProxyService($daemon);

        $this->assertTrue($service->set($site, 'http://127.0.0.1:3000'));
        $this->assertSame('http://127.0.0.1:3000', $site->fresh()->proxy_target);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Site reverse proxy set to http://127.0.0.1:3000',
        ]);
    }

    public function test_empty_target_clears_the_rule(): void
    {
        $site = Site::factory()->create(['proxy_target' => 'http://127.0.0.1:3000']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setReverseProxy')
            ->with($site->username, '')
            ->willReturn(true);

        $service = new ReverseProxyService($daemon);

        $this->assertTrue($service->set($site, ''));
        $this->assertNull($site->fresh()->proxy_target);
    }

    public function test_remote_and_unsafe_targets_are_rejected_before_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setReverseProxy');
        $service = new ReverseProxyService($daemon);

        foreach ([
            'http://example.com:3000',
            'ftp://127.0.0.1:3000',
            'http://127.0.0.1:3000/app',
            'http://user@127.0.0.1:3000',
            'http://127.0.0.1:3000; rm -rf /',
            'http://127.0.0.1:70000',
        ] as $target) {
            $this->assertFalse($service->isValidTarget($target));
        }

        $this->expectException(\InvalidArgumentException::class);
        $service->set($site, 'http://example.com:3000');
    }

    public function test_local_targets_are_valid(): void
    {
        $service = new ReverseProxyService($this->createMock(DaemonService::class));

        foreach (['http://127.0.0.1:3000', 'https://[::1]:8443', 'http://localhost:8080', ''] as $target) {
            $this->assertTrue($service->isValidTarget($target), $target);
        }
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['proxy_target' => 'http://127.0.0.1:3000']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setReverseProxy')->willReturn(false);

        $service = new ReverseProxyService($daemon);

        $this->assertFalse($service->set($site, 'http://localhost:8080'));
        $this->assertSame('http://127.0.0.1:3000', $site->fresh()->proxy_target);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['proxy_target' => 'http://127.0.0.1:3000']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setReverseProxy')->willThrowException(new \RuntimeException('daemon down'));

        $service = new ReverseProxyService($daemon);

        $this->assertFalse($service->set($site, ''));
        $this->assertSame('http://127.0.0.1:3000', $site->fresh()->proxy_target);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setReverseProxy');

        $service = new ReverseProxyService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, 'http://127.0.0.1:3000');
    }
}
