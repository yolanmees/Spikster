<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldPrune extends Command
{
    protected $signature = 'module:scaffold-prune {--path= : Directory containing manifest files} {--dry-run : Show removals without deleting}';

    protected $description = 'Remove orphaned .bak files without a matching manifest';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/scaffolds');
        }

        if (! File::isDirectory($path)) {
            $this->error('Directory not found: '.$path);

            return self::FAILURE;
        }

        $files = File::files($path);

        $backupFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '-manifest.json.bak')) {
                $backupFiles[] = $file->getPathname();
            }
        }

        if (empty($backupFiles)) {
            $this->info('No backup files found in '.$path);

            return self::SUCCESS;
        }

        sort($backupFiles);

        $dryRun = (bool) $this->option('dry-run');

        $removed = 0;
        $kept = 0;

        foreach ($backupFiles as $backupFile) {
            $manifestFile = substr($backupFile, 0, -4);

            if (File::exists($manifestFile)) {
                $kept++;

                continue;
            }

            $this->line(basename($backupFile));

            if (! $dryRun) {
                File::delete($backupFile);
            }

            $removed++;
        }

        $this->info(($dryRun ? 'Would remove' : 'Removed').': '.$removed.' | Kept: '.$kept);

        if ($dryRun) {
            $this->info('Dry run. No changes written.');
        }

        return self::SUCCESS;
    }
}
