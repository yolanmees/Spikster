<?php

namespace Tests\Unit;

use App\Models\Server;
use App\Models\Site;
use App\Services\DaemonService;
use App\Services\PreviewUrlService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreviewUrlServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_port_is_stable_per_site(): void
    {
        $site = Site::factory()->create();

        $this->assertSame(PreviewUrlService::PORT_BASE + $site->id, PreviewUrlService::portFor($site));
    }

    public function test_unsaved_site_has_no_port(): void
    {
        $site = Site::factory()->make();

        $this->expectException(\RuntimeException::class);
        PreviewUrlService::portFor($site);
    }

    public function test_url_uses_server_ip_and_preview_port(): void
    {
        $server = Server::factory()->create(['ip' => '203.0.113.10']);
        $site = Site::factory()->forServer($server)->create(['preview_port' => 8123]);

        $this->assertSame('http://203.0.113.10:8123/', PreviewUrlService::urlFor($site));
    }

    public function test_url_wraps_ipv6_addresses(): void
    {
        $server = Server::factory()->create(['ip' => '2001:db8::1']);
        $site = Site::factory()->forServer($server)->create(['preview_port' => 8123]);

        $this->assertSame('http://[2001:db8::1]:8123/', PreviewUrlService::urlFor($site));
    }

    public function test_url_is_null_when_preview_is_off_or_ip_is_bad(): void
    {
        $site = Site::factory()->create(['preview_port' => null]);
        $this->assertNull(PreviewUrlService::urlFor($site));

        $server = Server::factory()->create(['ip' => 'not-an-ip']);
        $site = Site::factory()->forServer($server)->create(['preview_port' => 8123]);
        $this->assertNull(PreviewUrlService::urlFor($site));
    }

    public function test_enable_calls_daemon_and_saves_port(): void
    {
        $site = Site::factory()->create(['preview_port' => null, 'basepath' => '/public']);
        $port = PreviewUrlService::portFor($site);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setPreview')
            ->with($site->username, $site->php, '/public', $port)
            ->willReturn(true);

        $service = new PreviewUrlService($daemon);

        $this->assertTrue($service->enable($site));
        $this->assertSame($port, $site->fresh()->preview_port);
    }

    public function test_disable_calls_daemon_with_zero_and_clears_port(): void
    {
        $site = Site::factory()->create(['preview_port' => 8123]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setPreview')
            ->with($site->username, $site->php, $site->basepath, 0)
            ->willReturn(true);

        $service = new PreviewUrlService($daemon);

        $this->assertTrue($service->disable($site));
        $this->assertNull($site->fresh()->preview_port);
    }

    public function test_disable_when_off_skips_daemon(): void
    {
        $site = Site::factory()->create(['preview_port' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setPreview');

        $this->assertTrue((new PreviewUrlService($daemon))->disable($site));
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['preview_port' => 8123]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setPreview')->willReturn(false);

        $service = new PreviewUrlService($daemon);

        $this->assertFalse($service->disable($site));
        $this->assertSame(8123, $site->fresh()->preview_port);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['preview_port' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setPreview')->willThrowException(new \RuntimeException('daemon down'));

        $service = new PreviewUrlService($daemon);

        $this->assertFalse($service->enable($site));
        $this->assertNull($site->fresh()->preview_port);
    }

    public function test_panel_site_cannot_get_preview(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setPreview');

        $service = new PreviewUrlService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->enable($site);
    }
}
