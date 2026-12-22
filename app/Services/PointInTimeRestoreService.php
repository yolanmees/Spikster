<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Site;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Queues a database only restore from the newest finished backup that was
 * made at or before a chosen moment. Files are never touched. With log
 * replay enabled, the daemon replays database logs from the backup moment
 * up to the exact second that was chosen.
 */
class PointInTimeRestoreService
{
    public function __construct(
        private BackupService $backupService,
        private Gate $gate,
    ) {}

    /**
     * @return array{backup_id: string, backup_at: string, replay_to: string, status: string, reason: string}
     */
    public function preview(?Authenticatable $user, Site $site, Carbon $target, bool $replayLogs = false): array
    {
        if (! $this->allowed($user, $site)) {
            return $this->result('', '', '', 'blocked', 'You cannot manage backups for this site.');
        }

        if ($target->isFuture()) {
            return $this->result('', '', '', 'blocked', 'The chosen time is in the future.');
        }

        $backup = $this->backupAt($site, $target);
        if (! $backup) {
            return $this->result('', '', '', 'none', 'No database backup finished at or before that time.');
        }

        $moment = $backup->completed_at ?? $backup->created_at;
        if (! $moment) {
            return $this->result('', '', '', 'none', 'No timestamp.');
        }
        $backupAt = $moment->toIso8601String();
        if ($replayLogs && ! $target->greaterThan($moment)) {
            return $this->result('', $backupAt, '', 'blocked', 'The chosen time must be later than the backup for log replay.');
        }

        $replayTo = $replayLogs ? $target->format('Y-m-d H:i:s') : '';
        $reason = $replayLogs
            ? 'Database backup found. Logs will replay to the exact second.'
            : 'Database backup found.';

        return $this->result((string) $backup->id, $backupAt, $replayTo, 'ready', $reason);
    }

    public function restore(
        ?Authenticatable $user,
        Site $site,
        Carbon $target,
        string $password = '',
        bool $replayLogs = false,
    ): bool {
        if (! $this->allowed($user, $site) || $target->isFuture()) {
            return false;
        }

        $backup = $this->backupAt($site, $target);
        if (! $backup || ! $backup->includes_database) {
            return false;
        }

        $moment = $backup->completed_at ?? $backup->created_at;
        if (! $moment) {
            return false;
        }
        if ($replayLogs && ! $target->greaterThan($moment)) {
            return false;
        }

        $options = [
            'restore_database' => true,
            'restore_files' => false,
            'password' => $password,
        ];
        if ($replayLogs) {
            $options['replay_from'] = $moment->format('Y-m-d H:i:s');
            $options['replay_to'] = $target->format('Y-m-d H:i:s');
        }

        return $this->backupService->restoreBackup($backup, $options);
    }

    private function backupAt(Site $site, Carbon $target): ?Backup
    {
        return Backup::where('site_id', $site->site_id)
            ->where('status', 'completed')
            ->where('includes_database', true)
            ->where(function ($query) use ($target): void {
                $query->where('completed_at', '<=', $target)
                    ->orWhere(function ($query) use ($target): void {
                        $query->whereNull('completed_at')->where('created_at', '<=', $target);
                    });
            })
            ->orderByRaw('COALESCE(completed_at, created_at) DESC')
            ->first();
    }

    /**
     * @return array{backup_id: string, backup_at: string, replay_to: string, status: string, reason: string}
     */
    private function result(string $backupId, string $backupAt, string $replayTo, string $status, string $reason): array
    {
        return [
            'backup_id' => $backupId,
            'backup_at' => $backupAt,
            'replay_to' => $replayTo,
            'status' => $status,
            'reason' => $reason,
        ];
    }

    private function allowed(?Authenticatable $user, Site $site): bool
    {
        if ($site->isPanel()) {
            return false;
        }

        if ($user instanceof Authenticatable) {
            return $this->gate->forUser($user)->allows('manageBackups', $site);
        }

        return $this->gate->allows('manageBackups', $site);
    }
}
