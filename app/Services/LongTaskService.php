<?php

namespace App\Services;

use App\Models\LongTask;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tracks long jobs so the owner can see status and cancel pending work.
 */
class LongTaskService
{
    /** @var array<int, string> */
    private const ACTIVE = ['queued', 'running'];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function start(
        string $kind,
        string $label,
        array $payload = [],
        int $total = 1,
        ?Authenticatable $user = null
    ): LongTask {
        return LongTask::create([
            'user_id' => $user?->getAuthIdentifier() ?? 0,
            'kind' => $kind,
            'label' => $label,
            'status' => 'queued',
            'total' => max(1, $total),
            'done' => 0,
            'payload' => $payload,
        ]);
    }

    /**
     * @return Collection<int, LongTask>
     */
    public function forUser(?Authenticatable $user): Collection
    {
        if ($user === null) {
            return new Collection;
        }

        return LongTask::where('user_id', $user->getAuthIdentifier())
            ->latest()
            ->limit(50)
            ->get();
    }

    public function markRunning(LongTask $task): void
    {
        if ($this->isCancelled($task)) {
            return;
        }

        $task->forceFill([
            'status' => 'running',
            'started_at' => $task->started_at ?? now(),
            'cancel_requested' => false,
        ])->save();
    }

    /**
     * Store the number of sites handled so far. A cancel from the panel wins.
     */
    public function advance(LongTask $task, int $done): void
    {
        if ($this->isCancelled($task)) {
            return;
        }

        $task->forceFill([
            'done' => min($task->total, max((int) $task->done, $done)),
        ])->save();
    }

    public function markDone(LongTask $task): void
    {
        if ($this->isCancelled($task)) {
            return;
        }

        $task->forceFill([
            'status' => 'done',
            'done' => $task->total,
            'finished_at' => now(),
        ])->save();
    }

    public function markFailed(LongTask $task, string $message): void
    {
        if ($this->isCancelled($task)) {
            return;
        }

        $task->forceFill([
            'status' => 'failed',
            'error_message' => $message,
            'finished_at' => now(),
        ])->save();
    }

    public function cancel(LongTask $task, ?Authenticatable $user): bool
    {
        if ($user === null || (int) $task->user_id !== (int) $user->getAuthIdentifier()) {
            return false;
        }

        if (! in_array($task->status, self::ACTIVE, true)) {
            return false;
        }

        $task->forceFill([
            'status' => 'cancelled',
            'cancel_requested' => true,
            'finished_at' => now(),
        ])->save();

        return true;
    }

    public function isCancelled(LongTask $task): bool
    {
        return (bool) LongTask::whereKey($task->getKey())->value('cancel_requested');
    }
}
