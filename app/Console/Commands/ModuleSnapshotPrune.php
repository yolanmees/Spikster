<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSnapshotPrune extends Command
{
    protected $signature = 'module:snapshot-prune {--path= : Directory containing snapshot files} {--keep=5 : Number of newest snapshots to keep} {--write : Delete old snapshot files}';

    protected $description = 'Prune old snapshot files';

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

        $keep = (int) $this->option('keep');

        if ($keep < 1) {
            $keep = 5;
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

        // sort by mtime descending
        usort($snapshotFiles, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        $toPrune = array_slice($snapshotFiles, $keep);

        $write = (bool) $this->option('write');

        $rows = [];

        foreach ($toPrune as $file) {
            if ($write) {
                File::delete($file);
                $rows[] = [basename($file), 'deleted'];
            } else {
                $rows[] = [basename($file), 'would delete'];
            }
        }

        if (empty($rows)) {
            $this->info('No snapshots to prune (keeping '.$keep.').');

            return self::SUCCESS;
        }

        $this->table(['Snapshot', 'Status'], $rows);
        $this->info('Snapshots to prune: '.count($toPrune).' (keeping '.$keep.')');

        if (! $write) {
            $this->warn('Run with --write to delete old snapshots.');
        }

        return self::SUCCESS;
    }
}
