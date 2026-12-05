<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\DotNetRuntimeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DotNetRuntimeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_sends_script_and_port_to_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runDotNetApp')
            ->with($site->username, 'start', 'app.dll', 5100)
            ->willReturn(['success' => true, 'output' => 'started']);

        $result = (new DotNetRuntimeService($daemon))->run($site, 'start', 'app.dll', 5100);

        $this->assertTrue($result['success']);
        $this->assertSame('started', $result['output']);
        $this->assertSame('app.dll', $site->fresh()->dotnet_script);
        $this->assertSame(5100, $site->fresh()->dotnet_port);
        $this->assertTrue($site->fresh()->dotnet_status);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => '.NET app started for '.$site->domain,
        ]);
    }

    public function test_stop_keeps_saved_script_and_port(): void
    {
        $site = Site::factory()->create([
            'dotnet_script' => 'server.dll',
            'dotnet_port' => 5200,
            'dotnet_status' => true,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runDotNetApp')
            ->with($site->username, 'stop', 'server.dll', 5200)
            ->willReturn(['success' => true, 'output' => 'stopped']);

        $result = (new DotNetRuntimeService($daemon))->run($site, 'stop');

        $this->assertTrue($result['success']);
        $fresh = $site->fresh();
        $this->assertSame('server.dll', $fresh->dotnet_script);
        $this->assertSame(5200, $fresh->dotnet_port);
        $this->assertFalse($fresh->dotnet_status);
    }

    public function test_invalid_action_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runDotNetApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid .NET action');

        (new DotNetRuntimeService($daemon))->run($site, 'start; id', 'app.dll', 5080);
    }

    public function test_unsafe_script_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runDotNetApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid .NET script name');

        (new DotNetRuntimeService($daemon))->run($site, 'start', "app.dll'; id; #", 5080);
    }

    public function test_script_path_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runDotNetApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid .NET script name');

        (new DotNetRuntimeService($daemon))->run($site, 'start', '../app.dll', 5080);
    }

    public function test_invalid_port_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runDotNetApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid .NET port');

        (new DotNetRuntimeService($daemon))->run($site, 'start', 'app.dll', 80);
    }

    public function test_panel_site_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runDotNetApp');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot run a .NET app for the panel site');

        (new DotNetRuntimeService($daemon))->run($site, 'start', 'app.dll', 5080);
    }

    public function test_failed_daemon_result_keeps_the_old_state(): void
    {
        $site = Site::factory()->create(['dotnet_status' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runDotNetApp')->willReturn(['success' => false, 'output' => 'dotnet: not found']);

        $result = (new DotNetRuntimeService($daemon))->run($site, 'start', 'app.dll', 5080);

        $this->assertFalse($result['success']);
        $this->assertSame('dotnet: not found', $result['output']);
        $this->assertFalse($site->fresh()->dotnet_status);
        $this->assertDatabaseMissing('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
        ]);
    }

    public function test_daemon_exception_returns_a_failure_message(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runDotNetApp')->willThrowException(new \RuntimeException('socket gone'));

        $result = (new DotNetRuntimeService($daemon))->run($site, 'start', 'app.dll', 5080);

        $this->assertFalse($result['success']);
        $this->assertSame('Cannot reach the daemon.', $result['output']);
    }
}
