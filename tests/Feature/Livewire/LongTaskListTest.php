<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Tasks\LongTaskList;
use App\Models\User;
use App\Services\LongTaskService;
use Livewire\Livewire;
use Tests\TestCase;

class LongTaskListTest extends TestCase
{
    public function test_list_shows_only_tasks_of_the_current_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $service = app(LongTaskService::class);
        $service->start('site.create', 'Create site mine.test', [], 1, $user);
        $service->start('site.create', 'Create site other.test', [], 1, $other);

        $this->actingAs($user);

        Livewire::test(LongTaskList::class)
            ->assertSee('Create site mine.test')
            ->assertDontSeeHtml('Create site other.test');
    }

    public function test_owner_can_cancel_a_task_from_the_list(): void
    {
        $user = User::factory()->create();
        $service = app(LongTaskService::class);
        $task = $service->start('site.create', 'Create site mine.test', [], 1, $user);

        $this->actingAs($user);

        Livewire::test(LongTaskList::class)
            ->call('cancel', $task->id);

        $this->assertDatabaseHas('long_tasks', [
            'id' => $task->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_other_user_cannot_cancel_a_task_from_the_list(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $service = app(LongTaskService::class);
        $task = $service->start('site.create', 'Create site mine.test', [], 1, $owner);

        $this->actingAs($other);

        Livewire::test(LongTaskList::class)
            ->call('cancel', $task->id);

        $this->assertDatabaseHas('long_tasks', [
            'id' => $task->id,
            'status' => 'queued',
        ]);
    }
}
