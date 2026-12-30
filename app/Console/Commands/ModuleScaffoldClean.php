<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldClean extends Command
{
    protected $signature = 'module:scaffold-clean {--path= : Directory containing manifest files} {--dry-run : Show removals without deleting}';

    protected $description = 'Remove .bak backup files for scaffold manifests';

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

        foreach ($backupFiles as $backupFile) {
            $this->line(basename($backupFile));

            if (! $dryRun) {
                File::delete($backupFile);
            }

            $removed++;
        }

        $this->info(($dryRun ? 'Would remove' : 'Removed').': '.$removed);

        if ($dryRun) {
            $this->info('Dry run. No changes written.');
        }

        return self::SUCCESS;
    }
}
