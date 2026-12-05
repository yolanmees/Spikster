<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiQueueWorkerTest extends TestCase
{
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_show_returns_worker_state(): void
    {
        $site = Site::factory()->create([
            'queue_name' => 'default',
            'queue_processes' => 2,
            'queue_status' => true,
        ]);

        $this->getJson("/api/sites/{$site->site_id}/queue-worker", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('queue', 'default')
            ->assertJsonPath('processes', 2)
            ->assertJsonPath('running', true);
    }

    public function test_start_saves_worker_through_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runQueueWorker')
            ->with($site->username, 'start', 'mail', 3)
            ->willReturn(['success' => true, 'output' => 'started']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/queue-worker", [
            'action' => 'start',
            'queue' => 'mail',
            'processes' => 3,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('queue', 'mail')
            ->assertJsonPath('processes', 3)
            ->assertJsonPath('running', true);

        $this->assertSame('mail', $site->fresh()->queue_name);
    }

    public function test_stop_clears_running_state(): void
    {
        $site = Site::factory()->create([
            'queue_name' => 'default',
            'queue_processes' => 2,
            'queue_status' => true,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runQueueWorker')
            ->with($site->username, 'stop', 'default', 2)
            ->willReturn(['success' => true, 'output' => 'stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/queue-worker", [
            'action' => 'stop',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('running', false);

        $this->assertFalse($site->fresh()->queue_status);
    }

    public function test_unsafe_queue_is_rejected_without_calling_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runQueueWorker');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/queue-worker", [
            'action' => 'start',
            'queue' => '../default',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_too_many_processes_is_rejected(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runQueueWorker');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/queue-worker", [
            'action' => 'start',
            'queue' => 'default',
            'processes' => 32,
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_unknown_action_is_rejected(): void
    {
        $site = Site::factory()->create();

        $this->postJson("/api/sites/{$site->site_id}/queue-worker", [
            'action' => 'restart',
        ], $this->headers)
            ->assertStatus(422);
    }

    public function test_daemon_failure_returns_error_and_keeps_state(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runQueueWorker')->willReturn(['success' => false, 'output' => 'supervisor: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/queue-worker", [
            'action' => 'start',
            'queue' => 'default',
        ], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertFalse($site->fresh()->queue_status);
    }
}
