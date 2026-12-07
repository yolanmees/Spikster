<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\LongTaskService;
use Tests\TestCase;

class LongTaskServiceTest extends TestCase
{
    public function test_start_creates_a_queued_task_for_the_owner(): void
    {
        $user = User::factory()->create();

        $task = app(LongTaskService::class)->start(
            'site.create',
            'Create site example.test',
            ['domain' => 'example.test'],
            1,
            $user
        );

        $this->assertDatabaseHas('long_tasks', [
            'id' => $task->id,
            'user_id' => $user->id,
            'kind' => 'site.create',
            'status' => 'queued',
            'total' => 1,
            'done' => 0,
        ]);

        $this->assertSame(['domain' => 'example.test'], $task->fresh()->payload);
    }

    public function test_owner_can_cancel_an_active_task(): void
    {
        $user = User::factory()->create();
        $service = app(LongTaskService::class);
        $task = $service->start('site.create', 'Create site example.test', [], 1, $user);

        $this->assertTrue($service->cancel($task, $user));

        $this->assertDatabaseHas('long_tasks', [
            'id' => $task->id,
            'status' => 'cancelled',
            'cancel_requested' => 1,
        ]);
    }

    public function test_other_user_cannot_cancel_a_task(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $service = app(LongTaskService::class);
        $task = $service->start('site.create', 'Create site example.test', [], 1, $owner);

        $this->assertFalse($service->cancel($task, $other));

        $this->assertDatabaseHas('long_tasks', [
            'id' => $task->id,
            'status' => 'queued',
            'cancel_requested' => 0,
        ]);
    }

    public function test_finished_task_cannot_be_cancelled(): void
    {
        $user = User::factory()->create();
        $service = app(LongTaskService::class);
        $task = $service->start('site.create', 'Create site example.test', [], 1, $user);
        $service->markDone($task);

        $this->assertFalse($service->cancel($task, $user));

        $this->assertDatabaseHas('long_tasks', ['id' => $task->id, 'status' => 'done']);
    }

    public function test_cancelled_task_stays_cancelled_when_the_job_starts(): void
    {
        $user = User::factory()->create();
        $service = app(LongTaskService::class);
        $task = $service->start('site.create', 'Create site example.test', [], 1, $user);
        $service->cancel($task, $user);
        $service->markRunning($task);
        $service->markDone($task);

        $this->assertDatabaseHas('long_tasks', [
            'id' => $task->id,
            'status' => 'cancelled',
            'done' => 0,
        ]);
    }

    public function test_for_user_only_returns_own_tasks(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $service = app(LongTaskService::class);
        $mine = $service->start('site.create', 'My task', [], 1, $user);
        $service->start('site.create', 'Other task', [], 1, $other);

        $tasks = $service->forUser($user);

        $this->assertCount(1, $tasks);
        $this->assertSame($mine->id, $tasks->first()->id);
    }
}
