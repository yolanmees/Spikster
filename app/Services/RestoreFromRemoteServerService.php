<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Restores a backup that lives on another managed server onto a site on a
 * third managed server. The archive streams between the two servers and is
 * never stored on the panel. Both source and target need backup access.
 */
class RestoreFromRemoteServerService
{
    public function __construct(
        private RemoteBackupTransferService $transfer,
        private BackupTransferService $localTransfer,
        private RemoteDaemonService $remote,
        private Gate $gate,
    ) {}

    /**
     * @return array<int, array<string, string>> Sites on other servers the user may use
     */
    public function targets(?Authenticatable $user, Site $source): array
    {
        $rows = [];
        $sites = Site::where('server_id', '!=', $source->server_id)
            ->with('server')
            ->orderBy('domain')
            ->get();

        foreach ($sites as $site) {
            if ($site->isPanel() || ! $this->allowed($user, $site)) {
                continue;
            }

            $rows[] = [
                'site_id' => (string) $site->site_id,
                'domain' => (string) $site->domain,
                'server_name' => (string) ($site->server->name ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, string>> Finished backups on other servers
     */
    public function backups(?Authenticatable $user, Site $target): array
    {
        $rows = [];

        foreach (Backup::where('status', 'completed')->with('site')->orderByDesc('created_at')->get() as $backup) {
            $source = $backup->site;

            if (! $source instanceof Site || $source->isPanel()
                || (string) $source->server_id === (string) $target->server_id
                || ! $this->allowed($user, $source)) {
                continue;
            }

            $path = (string) ($backup->filepath ?? '');
            if (! $this->transfer->isAllowedPath($path)) {
                continue;
            }

            $rows[] = [
                'id' => (string) $backup->id,
                'label' => '#'.$backup->id.' '.($backup->type ?: 'backup').' '.$source->domain.' '.($backup->created_at?->format('d-m-Y H:i') ?? ''),
            ];
        }

        return $rows;
    }

    public function restore(
        Backup $backup,
        Site $target,
        bool $restoreFiles,
        bool $restoreDatabase,
        string $password,
        ?Authenticatable $user,
    ): bool {
        if (! $restoreFiles && ! $restoreDatabase) {
            return false;
        }

        $source = $backup->site;
        if (! $source instanceof Site || $source->isPanel() || $target->isPanel()) {
            return false;
        }

        if ($source->site_id === $target->site_id
            || (string) $source->server_id === (string) $target->server_id) {
            return false;
        }

        if (! $backup->isComplete()
            || ($restoreFiles && ! $backup->includes_files)
            || ($restoreDatabase && ! $backup->includes_database)) {
            return false;
        }

        if ($backup->is_encrypted && $password === '') {
            return false;
        }

        $sourceServer = $source->server;
        $targetServer = $target->server;
        if (! $sourceServer instanceof Server || ! $targetServer instanceof Server) {
            return false;
        }

        $sourcePath = (string) ($backup->filepath ?? '');
        if (! $this->transfer->isAllowedPath($sourcePath)) {
            return false;
        }

        if (! $this->allowed($user, $source) || ! $this->allowed($user, $target)) {
            return false;
        }

        $checksum = (string) ($backup->checksum ?? '');

        $remotePath = '/tmp/spikster-restore-'.Str::uuid()->toString().'.tar.gz';
        $decryptedPath = '';

        try {
            $this->transfer->copy($sourceServer, $sourcePath, $targetServer, $remotePath);

            if ($checksum !== '') {
                $checked = $this->remote->send($targetServer, 'backup.checksum', [
                    'filepath' => $remotePath,
                ]);
                $output = (string) ($checked['output'] ?? '');
                if (! ($checked['success'] ?? false) || ! hash_equals($checksum, $output)) {
                    return false;
                }
            }

            $archive = $remotePath;
            if ($backup->is_encrypted) {
                $decrypted = $this->remote->send($targetServer, 'backup.decrypt', [
                    'filepath' => $remotePath,
                    'password' => $password,
                ]);
                $archive = (string) ($decrypted['output'] ?? '');
                if (! ($decrypted['success'] ?? false) || ! $this->transfer->isManagedTargetPath($archive)) {
                    return false;
                }

                $decryptedPath = $archive;
            }

            $result = $this->remote->send($targetServer, 'backup.restore', [
                'archive' => $archive,
                'username' => $target->username,
                'db_name' => $target->username,
                'db_root' => (string) $targetServer->database,
                'site_root' => '/home/'.$target->username.'/web',
                'restore_database' => $restoreDatabase ? 'true' : 'false',
                'restore_files' => $restoreFiles ? 'true' : 'false',
            ]);

            if (! ($result['success'] ?? false)) {
                return false;
            }

            Log::info('Remote backup restored on a third server', [
                'backup_id' => $backup->id,
                'source_server_id' => $source->server_id,
                'target_site_id' => $target->site_id,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Restore from remote server failed', [
                'backup_id' => $backup->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        } finally {
            if ($decryptedPath !== '') {
                $this->localTransfer->delete($targetServer, $decryptedPath);
            }

            $this->localTransfer->delete($targetServer, $remotePath);
        }
    }

    private function allowed(?Authenticatable $user, Site $site): bool
    {
        if ($user instanceof User) {
            return $this->gate->forUser($user)->allows('manageBackups', $site);
        }

        return $this->gate->allows('manageBackups', $site);
    }
}
