<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\QueueWorkerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QueueWorkerServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_sends_queue_and_processes_to_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runQueueWorker')
            ->with($site->username, 'start', 'default', 2)
            ->willReturn(['success' => true, 'output' => 'started']);

        $result = (new QueueWorkerService($daemon))->run($site, 'start', 'default', 2);

        $this->assertTrue($result['success']);
        $this->assertSame('started', $result['output']);
        $this->assertSame('default', $site->fresh()->queue_name);
        $this->assertSame(2, $site->fresh()->queue_processes);
        $this->assertTrue($site->fresh()->queue_status);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Queue worker started for '.$site->domain,
        ]);
    }

    public function test_stop_keeps_saved_queue_and_processes(): void
    {
        $site = Site::factory()->create([
            'queue_name' => 'mail',
            'queue_processes' => 3,
            'queue_status' => true,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runQueueWorker')
            ->with($site->username, 'stop', 'mail', 3)
            ->willReturn(['success' => true, 'output' => 'stopped']);

        $result = (new QueueWorkerService($daemon))->run($site, 'stop');

        $this->assertTrue($result['success']);
        $fresh = $site->fresh();
        $this->assertSame('mail', $fresh->queue_name);
        $this->assertSame(3, $fresh->queue_processes);
        $this->assertFalse($fresh->queue_status);
    }

    public function test_invalid_action_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runQueueWorker');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid queue worker action');

        (new QueueWorkerService($daemon))->run($site, 'start; id', 'default', 1);
    }

    public function test_unsafe_queue_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runQueueWorker');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid queue name');

        (new QueueWorkerService($daemon))->run($site, 'start', "default'; id; #", 1);
    }

    public function test_queue_path_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runQueueWorker');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid queue name');

        (new QueueWorkerService($daemon))->run($site, 'start', '../default', 1);
    }

    public function test_invalid_process_count_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runQueueWorker');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid process count');

        (new QueueWorkerService($daemon))->run($site, 'start', 'default', 0);
    }

    public function test_panel_site_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runQueueWorker');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot run a queue worker for the panel site');

        (new QueueWorkerService($daemon))->run($site, 'start', 'default', 1);
    }

    public function test_failed_daemon_result_keeps_the_old_state(): void
    {
        $site = Site::factory()->create(['queue_status' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runQueueWorker')->willReturn(['success' => false, 'output' => 'supervisor: not found']);

        $result = (new QueueWorkerService($daemon))->run($site, 'start', 'default', 1);

        $this->assertFalse($result['success']);
        $this->assertSame('supervisor: not found', $result['output']);
        $this->assertFalse($site->fresh()->queue_status);
        $this->assertDatabaseMissing('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
        ]);
    }

    public function test_daemon_exception_returns_a_failure_message(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runQueueWorker')->willThrowException(new \RuntimeException('socket gone'));

        $result = (new QueueWorkerService($daemon))->run($site, 'start', 'default', 1);

        $this->assertFalse($result['success']);
        $this->assertSame('Cannot reach the daemon.', $result['output']);
    }
}
