<?php

namespace App\Livewire\Tasks;

use App\Models\LongTask;
use App\Services\LongTaskService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class LongTaskList extends Component
{
    public function cancel(int $taskId, LongTaskService $service): void
    {
        $task = LongTask::find($taskId);

        if ($task === null || ! $service->cancel($task, auth()->user())) {
            session()->flash('error', 'This task cannot be cancelled.');

            return;
        }

        session()->flash('success', 'Task cancelled.');
    }

    public function render(LongTaskService $service): View
    {
        return view('livewire.tasks.long-task-list', [
            'tasks' => $service->forUser(auth()->user()),
        ]);
    }
}
