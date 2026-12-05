<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Site;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Queues a restore of the newest finished backup for every site the user may manage.
 * Sites without a usable backup are skipped and reported instead of stopping the run.
 */
class RestoreAllSitesService
{
    public function __construct(
        private BackupService $backupService,
        private Gate $gate,
    ) {}

    /**
     * @return array{results: array<int, array<string, string>>, queued: int, skipped: int}
     */
    public function restoreAll(?Authenticatable $user, bool $restoreFiles, bool $restoreDatabase): array
    {
        $results = [];
        $queued = 0;
        $skipped = 0;

        foreach ($this->targets($user, $restoreFiles, $restoreDatabase) as $target) {
            /** @var Site $site */
            $site = $target['site'];
            /** @var Backup|null $backup */
            $backup = $target['backup'];
            $reason = $target['reason'];

            if ($reason === null && $backup instanceof Backup) {
                $queuedNow = $this->backupService->restoreBackup($backup, [
                    'restore_files' => $restoreFiles,
                    'restore_database' => $restoreDatabase,
                ]);
                $reason = $queuedNow ? null : 'Restore could not be queued';
            }

            if ($reason !== null) {
                $skipped++;
            } else {
                $queued++;
            }

            $results[] = [
                'site_id' => (string) $site->site_id,
                'domain' => (string) $site->domain,
                'backup_id' => $backup?->id ? (string) $backup->id : '',
                'status' => $reason === null ? 'queued' : 'skipped',
                'reason' => $reason ?? '',
            ];
        }

        return [
            'results' => $results,
            'queued' => $queued,
            'skipped' => $skipped,
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function preview(?Authenticatable $user, bool $restoreFiles, bool $restoreDatabase): array
    {
        $rows = [];

        foreach ($this->targets($user, $restoreFiles, $restoreDatabase) as $target) {
            /** @var Site $site */
            $site = $target['site'];
            /** @var Backup|null $backup */
            $backup = $target['backup'];

            $rows[] = [
                'site_id' => (string) $site->site_id,
                'domain' => (string) $site->domain,
                'backup_id' => $backup?->id ? (string) $backup->id : '',
                'status' => $target['reason'] === null ? 'ready' : 'skipped',
                'reason' => $target['reason'] ?? '',
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array{site: Site, backup: Backup|null, reason: string|null}>
     */
    private function targets(?Authenticatable $user, bool $restoreFiles, bool $restoreDatabase): array
    {
        if (! $restoreFiles && ! $restoreDatabase) {
            return [];
        }

        $targets = [];

        foreach (Site::with('server')->orderBy('domain')->get() as $site) {
            if ($site->isPanel() || ! $this->allowed($user, $site)) {
                continue;
            }

            $backup = Backup::where('site_id', $site->site_id)
                ->where('status', 'completed')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

            $targets[] = [
                'site' => $site,
                'backup' => $backup,
                'reason' => $this->reason($backup, $restoreFiles, $restoreDatabase),
            ];
        }

        return $targets;
    }

    private function allowed(?Authenticatable $user, Site $site): bool
    {
        if ($user instanceof Authenticatable) {
            return $this->gate->forUser($user)->allows('manageBackups', $site);
        }

        return $this->gate->allows('manageBackups', $site);
    }

    private function reason(?Backup $backup, bool $restoreFiles, bool $restoreDatabase): ?string
    {
        if (! $backup instanceof Backup) {
            return 'No finished backup';
        }

        if ($backup->is_encrypted) {
            return 'Encrypted backup needs a password';
        }

        if ($restoreFiles && ! $backup->includes_files) {
            return 'Latest backup has no files';
        }

        if ($restoreDatabase && ! $backup->includes_database) {
            return 'Latest backup has no database';
        }

        if (! $backup->exists()) {
            return 'Backup file is missing';
        }

        if (! $backup->verifyIntegrity()) {
            return 'Backup integrity check failed';
        }

        return null;
    }
}
