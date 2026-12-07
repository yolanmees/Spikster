<?php

namespace Tests\Feature;

use App\Jobs\Database\InstallPhpMyAdminSSH;
use App\Models\Site;
use App\Services\RemoteDaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class InstallPhpMyAdminJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_installs_package_through_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'server.package-install', ['package' => 'phpmyadmin'])
            ->willReturn(['success' => true]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        (new InstallPhpMyAdminSSH($site))->handle($daemon);

        $this->assertTrue(true);
    }

    public function test_job_fails_when_daemon_reports_failure(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willReturn(['success' => false]);

        $this->expectException(RuntimeException::class);

        (new InstallPhpMyAdminSSH($site))->handle($daemon);
    }
}
