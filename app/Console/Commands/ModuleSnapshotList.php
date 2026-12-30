<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSnapshotList extends Command
{
    protected $signature = 'module:snapshot-list {--path= : Directory containing snapshot files}';

    protected $description = 'List snapshot files in a directory';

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

        $files = File::files($path);

        $snapshotFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.json')) {
                $snapshotFiles[] = $file->getPathname();
            }
        }

        if (empty($snapshotFiles)) {
            $this->info('No snapshot files found in '.$path);

            return self::SUCCESS;
        }

        sort($snapshotFiles);

        $rows = [];

        foreach ($snapshotFiles as $snapshotFile) {
            $decoded = json_decode(File::get($snapshotFile), true);

            $count = is_array($decoded) ? count($decoded) : 0;

            $modified = date('Y-m-d H:i:s', (int) filemtime($snapshotFile));

            $rows[] = [
                basename($snapshotFile),
                $count,
                $modified,
            ];
        }

        $this->table(['File', 'Entries', 'Modified'], $rows);
        $this->info('Total snapshot files: '.count($rows));

        return self::SUCCESS;
    }
}
