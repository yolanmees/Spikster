<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Holds an uploaded migration backup between a panel preview and a restore.
 *
 * The preview reads the backup and reports which parts can be restored. It
 * keeps the upload in a temporary file behind a one use token. The restore
 * hands that file to the normal migration backup restore service, so the
 * permission checks and daemon call stay in one place.
 */
class MigrationPanelRestoreService
{
    public const TOKEN_TTL_MINUTES = 15;

    public function __construct(
        protected MigrationBackupReader $reader,
        protected MigrationBackupRestoreService $restore,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(?UploadedFile $file): array
    {
        if (! $file || ! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'Choose a tar.gz migration backup.']);
        }

        if (! $this->reader->isBackup($file)) {
            throw ValidationException::withMessages(['file' => 'Choose a tar.gz migration backup.']);
        }

        if ($file->getSize() > MigrationPanelImportService::MAX_BACKUP_BYTES) {
            throw ValidationException::withMessages(['file' => 'Choose a backup archive of at most 20 MB.']);
        }

        $backup = $this->reader->read($file);
        $files = $this->hasPart($backup['other_files'], 'files.tar.gz');
        $database = $this->hasPart($backup['other_files'], 'database.sql.gz');

        if (! $files && ! $database) {
            throw ValidationException::withMessages(['file' => 'The backup has no files or database part to restore.']);
        }

        $token = bin2hex(random_bytes(16));
        $path = sys_get_temp_dir().'/spikster-migration-restore-panel-'.$token.'.tar.gz';
        if (! copy((string) $file->getRealPath(), $path)) {
            throw ValidationException::withMessages(['file' => 'The backup could not be kept for the restore.']);
        }

        Cache::put($this->cacheKey($token), [
            'path' => $path,
            'filename' => $file->getClientOriginalName(),
            'files' => $files,
            'database' => $database,
        ], now()->addMinutes(self::TOKEN_TTL_MINUTES));

        return [
            'token' => $token,
            'filename' => $file->getClientOriginalName(),
            'export_file' => $backup['export_file'],
            'files' => $files,
            'database' => $database,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function restore(string $token, Site $target, bool $restoreFiles, bool $restoreDatabase): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $token)) {
            return $this->error('Invalid restore token. Start the preview again.');
        }

        $held = Cache::pull($this->cacheKey($token));
        if (! is_array($held) || ! isset($held['path'], $held['filename'])) {
            return $this->error('Restore preview expired. Start the preview again.');
        }

        $path = (string) $held['path'];
        try {
            if (! $restoreFiles && ! $restoreDatabase) {
                return $this->error('Pick files or the database to restore.');
            }

            if (($restoreFiles && empty($held['files'])) || ($restoreDatabase && empty($held['database']))) {
                return $this->error('The backup does not have that part. Start a new preview.');
            }

            if (! is_file($path)) {
                return $this->error('Restore preview expired. Start the preview again.');
            }

            $file = new UploadedFile($path, (string) $held['filename'], 'application/gzip', null, true);
            $queued = $this->restore->restore(
                Auth::user(),
                $file,
                $target,
                $restoreFiles,
                $restoreDatabase,
            );

            if (! $queued) {
                return $this->error('Migration backup cannot be restored to that site.');
            }

            $parts = array_filter([
                $restoreFiles ? 'files' : null,
                $restoreDatabase ? 'database' : null,
            ]);

            return [
                'success' => true,
                'message' => 'Restore queued for '.$target->domain.' from '.(string) $held['filename']
                    .' ('.implode(', ', $parts).').',
            ];
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * @param  list<string>  $entries
     */
    private function hasPart(array $entries, string $part): bool
    {
        foreach ($entries as $entry) {
            if (basename($entry) === $part) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function error(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }

    private function cacheKey(string $token): string
    {
        return 'spikster:migration-restore-panel:'.$token;
    }
}
