<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\QueueWorker;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QueueWorkerTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_shows_saved_worker(): void
    {
        $site = Site::factory()->create([
            'queue_name' => 'mail',
            'queue_processes' => 3,
            'queue_status' => true,
        ]);

        Livewire::test(QueueWorker::class, ['siteId' => $site->site_id])
            ->assertSet('queue', 'mail')
            ->assertSet('processes', 3)
            ->assertSee('Status: running');
    }

    public function test_start_shows_daemon_output(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runQueueWorker')
            ->with($site->username, 'start', 'default', 2)
            ->willReturn(['success' => true, 'output' => 'worker started']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(QueueWorker::class, ['siteId' => $site->site_id])
            ->set('queue', 'default')
            ->set('processes', 2)
            ->call('start')
            ->assertSee('Queue worker started.')
            ->assertSee('worker started');

        $this->assertTrue($site->fresh()->queue_status);
    }

    public function test_stop_clears_running_state(): void
    {
        $site = Site::factory()->create(['queue_status' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runQueueWorker')
            ->with($site->username, 'stop', 'default', 1)
            ->willReturn(['success' => true, 'output' => 'worker stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(QueueWorker::class, ['siteId' => $site->site_id])
            ->call('stop')
            ->assertSee('Queue worker stopped.');

        $this->assertFalse($site->fresh()->queue_status);
    }

    public function test_failed_run_shows_the_error(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runQueueWorker')->willReturn(['success' => false, 'output' => 'supervisor: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(QueueWorker::class, ['siteId' => $site->site_id])
            ->set('queue', 'default')
            ->call('start')
            ->assertSee('Queue worker start failed.')
            ->assertSee('supervisor: not found');
    }

    public function test_unsafe_queue_never_reaches_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runQueueWorker');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(QueueWorker::class, ['siteId' => $site->site_id])
            ->set('queue', "default'; id; #")
            ->call('start')
            ->assertSee('Invalid queue name');
    }
}
