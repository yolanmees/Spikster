<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\PythonRuntimeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PythonRuntimeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_sends_script_and_port_to_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runPythonApp')
            ->with($site->username, 'start', 'app.py', 8100)
            ->willReturn(['success' => true, 'output' => 'started']);

        $result = (new PythonRuntimeService($daemon))->run($site, 'start', 'app.py', 8100);

        $this->assertTrue($result['success']);
        $this->assertSame('started', $result['output']);
        $this->assertSame('app.py', $site->fresh()->python_script);
        $this->assertSame(8100, $site->fresh()->python_port);
        $this->assertTrue($site->fresh()->python_status);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Python app started for '.$site->domain,
        ]);
    }

    public function test_stop_keeps_saved_script_and_port(): void
    {
        $site = Site::factory()->create([
            'python_script' => 'server.py',
            'python_port' => 8200,
            'python_status' => true,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runPythonApp')
            ->with($site->username, 'stop', 'server.py', 8200)
            ->willReturn(['success' => true, 'output' => 'stopped']);

        $result = (new PythonRuntimeService($daemon))->run($site, 'stop');

        $this->assertTrue($result['success']);
        $fresh = $site->fresh();
        $this->assertSame('server.py', $fresh->python_script);
        $this->assertSame(8200, $fresh->python_port);
        $this->assertFalse($fresh->python_status);
    }

    public function test_invalid_action_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runPythonApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Python action');

        (new PythonRuntimeService($daemon))->run($site, 'start; id', 'app.py', 8000);
    }

    public function test_unsafe_script_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runPythonApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Python script name');

        (new PythonRuntimeService($daemon))->run($site, 'start', "app.py'; id; #", 8000);
    }

    public function test_script_path_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runPythonApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Python script name');

        (new PythonRuntimeService($daemon))->run($site, 'start', '../app.py', 8000);
    }

    public function test_invalid_port_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runPythonApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Python port');

        (new PythonRuntimeService($daemon))->run($site, 'start', 'app.py', 80);
    }

    public function test_panel_site_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runPythonApp');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot run a Python app for the panel site');

        (new PythonRuntimeService($daemon))->run($site, 'start', 'app.py', 8000);
    }

    public function test_failed_daemon_result_keeps_the_old_state(): void
    {
        $site = Site::factory()->create(['python_status' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runPythonApp')->willReturn(['success' => false, 'output' => 'gunicorn: not found']);

        $result = (new PythonRuntimeService($daemon))->run($site, 'start', 'app.py', 8000);

        $this->assertFalse($result['success']);
        $this->assertSame('gunicorn: not found', $result['output']);
        $this->assertFalse($site->fresh()->python_status);
        $this->assertDatabaseMissing('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
        ]);
    }

    public function test_daemon_exception_returns_a_failure_message(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runPythonApp')->willThrowException(new \RuntimeException('socket gone'));

        $result = (new PythonRuntimeService($daemon))->run($site, 'start', 'app.py', 8000);

        $this->assertFalse($result['success']);
        $this->assertSame('Cannot reach the daemon.', $result['output']);
    }
}
