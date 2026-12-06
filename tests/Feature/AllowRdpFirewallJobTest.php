<?php

namespace Tests\Feature;

use App\Jobs\Server\AllowRdpFirewallSSH;
use App\Models\Site;
use App\Services\RemoteDaemonService;
use RuntimeException;
use Tests\TestCase;

class AllowRdpFirewallJobTest extends TestCase
{
    public function test_job_opens_the_rdp_port_through_the_site_server_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->server->getKey()),
                'server.firewall-allow-rdp'
            )
            ->willReturn(['success' => true]);

        (new AllowRdpFirewallSSH($site))->handle($daemon);

        $this->assertTrue(true);
    }

    public function test_job_fails_when_the_daemon_reports_failure(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willReturn(['success' => false]);

        $this->expectException(RuntimeException::class);

        (new AllowRdpFirewallSSH($site))->handle($daemon);
    }
}
