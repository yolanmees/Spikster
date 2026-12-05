<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\NodeRuntimeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NodeRuntimeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_sends_script_and_port_to_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runNodeApp')
            ->with($site->username, 'start', 'app.js', 3100)
            ->willReturn(['success' => true, 'output' => 'started']);

        $result = (new NodeRuntimeService($daemon))->run($site, 'start', 'app.js', 3100);

        $this->assertTrue($result['success']);
        $this->assertSame('started', $result['output']);
        $this->assertSame('app.js', $site->fresh()->node_script);
        $this->assertSame(3100, $site->fresh()->node_port);
        $this->assertTrue($site->fresh()->node_status);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Node app started for '.$site->domain,
        ]);
    }

    public function test_stop_keeps_saved_script_and_port(): void
    {
        $site = Site::factory()->create([
            'node_script' => 'server.mjs',
            'node_port' => 3200,
            'node_status' => true,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runNodeApp')
            ->with($site->username, 'stop', 'server.mjs', 3200)
            ->willReturn(['success' => true, 'output' => 'stopped']);

        $result = (new NodeRuntimeService($daemon))->run($site, 'stop');

        $this->assertTrue($result['success']);
        $fresh = $site->fresh();
        $this->assertSame('server.mjs', $fresh->node_script);
        $this->assertSame(3200, $fresh->node_port);
        $this->assertFalse($fresh->node_status);
    }

    public function test_invalid_action_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runNodeApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Node action');

        (new NodeRuntimeService($daemon))->run($site, 'start; id', 'app.js', 3000);
    }

    public function test_unsafe_script_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runNodeApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Node script name');

        (new NodeRuntimeService($daemon))->run($site, 'start', "app.js'; id; #", 3000);
    }

    public function test_script_path_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runNodeApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Node script name');

        (new NodeRuntimeService($daemon))->run($site, 'start', '../app.js', 3000);
    }

    public function test_invalid_port_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runNodeApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Node port');

        (new NodeRuntimeService($daemon))->run($site, 'start', 'app.js', 80);
    }

    public function test_panel_site_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runNodeApp');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot run a Node app for the panel site');

        (new NodeRuntimeService($daemon))->run($site, 'start', 'app.js', 3000);
    }

    public function test_failed_daemon_result_keeps_the_old_state(): void
    {
        $site = Site::factory()->create(['node_status' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runNodeApp')->willReturn(['success' => false, 'output' => 'pm2: not found']);

        $result = (new NodeRuntimeService($daemon))->run($site, 'start', 'app.js', 3000);

        $this->assertFalse($result['success']);
        $this->assertSame('pm2: not found', $result['output']);
        $this->assertFalse($site->fresh()->node_status);
        $this->assertDatabaseMissing('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
        ]);
    }

    public function test_daemon_exception_returns_a_failure_message(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runNodeApp')->willThrowException(new \RuntimeException('socket gone'));

        $result = (new NodeRuntimeService($daemon))->run($site, 'start', 'app.js', 3000);

        $this->assertFalse($result['success']);
        $this->assertSame('Cannot reach the daemon.', $result['output']);
    }
}
