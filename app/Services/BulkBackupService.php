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
     * @return array{results: array<int, array<string, string>>, queued: int, skipped: int, failed: int}
     */
    public function backup(array $siteIds, ?Authenticatable $user = null): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $siteIds),
            static fn (string $id): bool => $id !== ''
        )));

        $results = [];
        $queued = 0;
        $skipped = 0;
        $failed = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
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

        return [
            'results' => $results,
            'queued' => $queued,
            'skipped' => $skipped,
            'failed' => $failed,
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
