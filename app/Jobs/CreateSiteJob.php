<?php

namespace App\Jobs;

use App\Events\SiteCreatedByJob;
use App\Models\LongTask;
use App\Services\LongTaskService;
use App\Services\SiteService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CreateSiteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 1;

    public function __construct(
        /** @var array<string, mixed> */
        public array $data,
        public int $userId = 0,
        public ?int $taskId = null,
    ) {}

    public function handle(SiteService $siteService, LongTaskService $tasks): void
    {
        $task = $this->taskId === null ? null : LongTask::find($this->taskId);

        if ($task !== null && $tasks->isCancelled($task)) {
            return;
        }

        if ($task !== null) {
            $tasks->markRunning($task);
        }

        try {
            $siteService->createSite($this->data);

            // Broadcast to the creating user so their UI updates without polling.
            if ($this->userId > 0) {
                SiteCreatedByJob::dispatch($this->userId, $this->data['domain']);
            }

            if ($task !== null) {
                $tasks->markDone($task);
            }
        } catch (\Throwable $e) {
            if ($task !== null) {
                $tasks->markFailed($task, $e->getMessage());
            }

            Log::error('CreateSiteJob failed: '.$e->getMessage());
            throw $e;
        }
    }
}
