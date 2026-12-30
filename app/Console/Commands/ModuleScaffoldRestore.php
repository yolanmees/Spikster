<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldRestore extends Command
{
    protected $signature = 'module:scaffold-restore {--path= : Directory containing manifest files} {--dry-run : Show restores without writing}';

    protected $description = 'Restore scaffold manifest files from .bak copies';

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

        $manifestFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '-manifest.json')) {
                $manifestFiles[] = $file->getPathname();
            }
        }

        if (empty($manifestFiles)) {
            $this->info('No manifest files found in '.$path);

            return self::SUCCESS;
        }

        sort($manifestFiles);

        $dryRun = (bool) $this->option('dry-run');

        $restored = 0;
        $skipped = 0;

        foreach ($manifestFiles as $manifestFile) {
            $backupPath = $manifestFile.'.bak';

            if (! File::exists($backupPath)) {
                $skipped++;

                continue;
            }

            $this->line(basename($manifestFile).': restore from backup');

            if (! $dryRun) {
                File::copy($backupPath, $manifestFile);
            }

            $restored++;
        }

        $this->info('Restored: '.$restored.' | Skipped: '.$skipped);

        if ($dryRun) {
            $this->info('Dry run. No changes written.');
        }

        return self::SUCCESS;
    }
}
