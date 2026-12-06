<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Restores files and the database from an uploaded migration backup.
 *
 * The migration parts are put into the layout the Go daemon uses for a full
 * backup. The staged archive is then handed to the normal backup restore
 * service, so access checks and daemon calls stay in one place.
 */
class MigrationBackupRestoreService
{
    private const FILES_PART = 'files.tar.gz';

    private const DATABASE_PART = 'database.sql.gz';

    public function __construct(
        private MigrationBackupReader $reader,
        private BackupService $backupService,
        private RestoreToOtherServerService $crossServer,
        private Gate $gate,
    ) {}

    public function restore(
        ?Authenticatable $user,
        UploadedFile $file,
        Site $target,
        bool $restoreFiles,
        bool $restoreDatabase,
    ): bool {
        if (! $restoreFiles && ! $restoreDatabase) {
            return false;
        }

        if (! $this->allowed($user, $target)) {
            return false;
        }

        $source = $this->sourceFor($user, $target);
        if (! $source instanceof Site) {
            return false;
        }

        try {
            $parts = $this->parts($file);
            if (($restoreFiles && ! isset($parts[self::FILES_PART]))
                || ($restoreDatabase && ! isset($parts[self::DATABASE_PART]))) {
                return false;
            }

            $dir = sys_get_temp_dir().'/spikster-migration-restore-'.Str::uuid()->toString();
            $inner = $dir.'/migration';
            mkdir($inner, 0750, true);

            try {
                foreach ([self::FILES_PART => $restoreFiles, self::DATABASE_PART => $restoreDatabase] as $part => $wanted) {
                    if (! $wanted) {
                        continue;
                    }

                    $entry = $parts[$part];
                    $this->run(['tar', '-xzf', (string) $file->getRealPath(), '-C', $inner, '--', $entry]);

                    $entryPath = preg_replace('#^\./#', '', $entry) ?? $entry;
                    $extracted = $inner.'/'.$entryPath;
                    if (! is_file($extracted)) {
                        return false;
                    }

                    if ($extracted !== $inner.'/'.$part && ! copy($extracted, $inner.'/'.$part)) {
                        return false;
                    }
                }

                $archive = $dir.'/archive.tar.gz';
                $this->run(['tar', '-czf', $archive, '-C', $dir, 'migration']);

                $backup = new Backup([
                    'site_id' => $source->site_id,
                    'server_id' => $source->server_id,
                    'type' => 'full',
                    'status' => 'completed',
                    'filename' => $file->getClientOriginalName(),
                    'filepath' => $archive,
                    'size_bytes' => filesize($archive),
                    'compressed_size_bytes' => filesize($archive),
                    'storage_location' => 'local',
                    'includes_files' => $restoreFiles,
                    'includes_database' => $restoreDatabase,
                    'checksum' => hash_file('sha256', $archive),
                    'metadata' => ['source' => 'migration_backup'],
                ]);

                if ((string) $source->server_id === (string) $target->server_id) {
                    $queued = $this->backupService->restoreBackup($backup, [
                        'target_site' => $target,
                        'restore_files' => $restoreFiles,
                        'restore_database' => $restoreDatabase,
                    ]);
                } else {
                    $queued = $this->crossServer->restore(
                        $backup,
                        $target,
                        $restoreFiles,
                        $restoreDatabase,
                        '',
                        $user,
                    );
                }

                if ($queued) {
                    Log::info('Migration backup restore queued', [
                        'target_site_id' => $target->site_id,
                        'target_server_id' => $target->server_id,
                        'restore_files' => $restoreFiles,
                        'restore_database' => $restoreDatabase,
                    ]);
                }

                return $queued;
            } finally {
                (new Process(['rm', '-rf', $dir]))->run();
            }
        } catch (Throwable $e) {
            Log::warning('Migration backup restore failed', [
                'target_site_id' => $target->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @return array<string, string> Part name to archive entry name
     */
    private function parts(UploadedFile $file): array
    {
        $backup = $this->reader->read($file);
        $parts = [];

        foreach ($backup['other_files'] as $entry) {
            $name = basename($entry);
            if (in_array($name, [self::FILES_PART, self::DATABASE_PART], true)) {
                $parts[$name] = $entry;
            }
        }

        return $parts;
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command): void
    {
        $process = new Process($command);
        $process->setTimeout(60);
        $process->mustRun();
    }

    private function allowed(?Authenticatable $user, Site $target): bool
    {
        if ($user instanceof Authenticatable) {
            return $this->gate->forUser($user)->allows('manageBackups', $target);
        }

        return $this->gate->allows('manageBackups', $target);
    }

    /**
     * Find the site the staged backup belongs to for a target.
     * Local targets use themselves. Remote targets need a local site on the
     * panel server so the cross server restore can send the archive there.
     */
    public function sourceFor(?Authenticatable $user, Site $target): ?Site
    {
        if ($target->isPanel()) {
            return null;
        }

        $server = $target->server;
        if (! $server instanceof Server) {
            return null;
        }

        if ($server->isDefault()) {
            return $this->allowed($user, $target) ? $target : null;
        }

        $default = Server::where('default', true)->first();
        if (! $default instanceof Server) {
            return null;
        }

        foreach (Site::whereHas('server', fn ($query) => $query->where('default', true))
            ->where('panel', false)
            ->orderBy('domain')
            ->get() as $source) {
            if ($this->allowed($user, $source)) {
                return $source;
            }
        }

        return null;
    }
}
