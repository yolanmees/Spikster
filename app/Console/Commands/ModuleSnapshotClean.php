<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSnapshotClean extends Command
{
    protected $signature = 'module:snapshot-clean {--path= : Directory containing snapshot files} {--days=30 : Age threshold in days} {--write : Delete old snapshot files}';

    protected $description = 'Clean old snapshot files';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/snapshots');
        }

        if (! File::isDirectory($path)) {
            $this->error('Snapshot directory not found: '.$path);

            return self::FAILURE;
        }

        $days = (int) $this->option('days');

        if ($days < 1) {
            $days = 30;
        }

        $threshold = time() - ($days * 86400);

        $files = File::files($path);

        $snapshotFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.json')) {
                $snapshotFiles[] = $file->getPathname();
            }
        }

        $write = (bool) $this->option('write');

        $rows = [];
        $count = 0;

        foreach ($snapshotFiles as $snapshotFile) {
            if (filemtime($snapshotFile) >= $threshold) {
                continue;
            }

            $count++;

            if ($write) {
                File::delete($snapshotFile);
                $rows[] = [basename($snapshotFile), 'deleted'];
            } else {
                $rows[] = [basename($snapshotFile), 'would delete'];
            }
        }

        if (empty($rows)) {
            $this->info('No snapshots older than '.$days.' days.');

            return self::SUCCESS;
        }

        $this->table(['Snapshot', 'Status'], $rows);
        $this->info('Snapshots to clean: '.$count);

        if (! $write) {
            $this->warn('Run with --write to delete old snapshots.');
        }

        return self::SUCCESS;
    }
}
