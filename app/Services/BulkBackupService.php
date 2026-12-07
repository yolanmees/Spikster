<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Site;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;

/**
 * Queues a full backup for each selected site the user may manage.
 * One failing site does not stop the other sites from being queued.
 */
class BulkBackupService
{
    public function __construct(
        private BackupService $backupService,
        private Gate $gate,
    ) {}

    /**
     * @param  array<int, mixed>  $siteIds
     * @return array{results: array<int, array<string, string>>, queued: int, skipped: int, failed: int, cancelled: int, task_id: int}
     */
    public function backup(array $siteIds, ?Authenticatable $user = null, ?LongTaskService $tasks = null): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $siteIds),
            static fn (string $id): bool => $id !== ''
        )));

        if ($ids === []) {
            return ['results' => [], 'queued' => 0, 'skipped' => 0, 'failed' => 0, 'cancelled' => 0, 'task_id' => 0];
        }

        $tasks ??= app(LongTaskService::class);
        $task = $tasks->start('bulk_backup', 'Bulk backup', total: count($ids), user: $user);
        $tasks->markRunning($task);

        $results = [];
        $queued = 0;
        $skipped = 0;
        $failed = 0;
        $cancelled = 0;
        $processed = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($tasks->isCancelled($task)) {
                $cancelled = count($ids) - $processed;

                break;
            }

            $processed++;
            $tasks->advance($task, $processed);

            if ($site->isPanel() || ! $this->allowed($user, $site)) {
                $skipped++;
                $results[] = $this->result($site, 'skipped', 'Site cannot be backed up');

                continue;
            }

            try {
                $backup = $this->backupService->createFullBackup($site);
                $status = $backup->status === 'completed' ? 'queued' : 'failed';
            } catch (\Throwable $e) {
                Log::warning('Bulk backup could not be queued', [
                    'site_id' => (string) $site->site_id,
                ]);
                $status = 'failed';
            }

            if ($status === 'queued') {
                $queued++;
            } else {
                $failed++;
            }

            $results[] = $this->result($site, $status, '');
        }

        $tasks->markDone($task);

        return [
            'results' => $results,
            'queued' => $queued,
            'skipped' => $skipped,
            'failed' => $failed,
            'cancelled' => $cancelled,
            'task_id' => (int) $task->getKey(),
        ];
    }

    /** @return array<string, string> */
    private function result(Site $site, string $status, string $reason): array
    {
        return [
            'site_id' => (string) $site->site_id,
            'domain' => (string) $site->domain,
            'status' => $status,
            'reason' => $reason,
        ];
    }

    private function allowed(?Authenticatable $user, Site $site): bool
    {
        if ($user instanceof Authenticatable) {
            return $this->gate->forUser($user)->allows('manageBackups', $site);
        }

        return $this->gate->allows('manageBackups', $site);
    }
}
