<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Site;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Queues a finished backup onto another site on the same server.
 * Both the source backup and the target site need backup access.
 */
class RestoreToSiteService
{
    public function __construct(
        private BackupService $backupService,
        private Gate $gate,
    ) {}

    public function restore(
        Backup $backup,
        Site $target,
        bool $restoreFiles,
        bool $restoreDatabase,
        string $password = '',
        ?Authenticatable $user = null,
    ): bool {
        if (! $restoreFiles && ! $restoreDatabase) {
            return false;
        }

        $source = $backup->site;
        if (! $source instanceof Site || $source->site_id === $target->site_id) {
            return false;
        }

        if ($source->isPanel() || $target->isPanel()) {
            return false;
        }

        if ((string) $source->server_id !== (string) $target->server_id) {
            return false;
        }

        if (! $this->allowed($user, $source) || ! $this->allowed($user, $target)) {
            return false;
        }

        if (($restoreFiles && ! $backup->includes_files)
            || ($restoreDatabase && ! $backup->includes_database)) {
            return false;
        }

        return $this->backupService->restoreBackup($backup, [
            'target_site' => $target,
            'restore_files' => $restoreFiles,
            'restore_database' => $restoreDatabase,
            'password' => $password,
        ]);
    }

    /**
     * @return array<int, array<string, string>> Sites the user may use as a restore target
     */
    public function targets(?Authenticatable $user, Site $source): array
    {
        $rows = [];
        foreach (Site::where('server_id', $source->server_id)->orderBy('domain')->get() as $site) {
            if ($site->site_id === $source->site_id || $site->isPanel() || ! $this->allowed($user, $site)) {
                continue;
            }

            $rows[] = [
                'site_id' => (string) $site->site_id,
                'domain' => (string) $site->domain,
            ];
        }

        return $rows;
    }

    private function allowed(?Authenticatable $user, Site $site): bool
    {
        if ($user instanceof Authenticatable) {
            return $this->gate->forUser($user)->allows('manageBackups', $site);
        }

        return $this->gate->allows('manageBackups', $site);
    }
}
