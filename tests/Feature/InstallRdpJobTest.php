<?php

namespace Tests\Feature;

use App\Jobs\Server\InstallRdpSSH;
use App\Models\Server;
use App\Services\RemoteDaemonService;
use RuntimeException;
use Tests\TestCase;

class InstallRdpJobTest extends TestCase
{
    public function test_job_installs_xrdp_through_the_daemon(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($this->callback(fn (Server $arg) => $arg->getKey() === $server->getKey()), 'server.package-install', ['package' => 'xrdp'])
            ->willReturn(['success' => true]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        (new InstallRdpSSH($server))->handle($daemon);

        $this->assertTrue(true);
    }

    public function test_job_fails_when_the_daemon_reports_failure(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willReturn(['success' => false]);

        $this->expectException(RuntimeException::class);

        (new InstallRdpSSH($server))->handle($daemon);
    }
}
