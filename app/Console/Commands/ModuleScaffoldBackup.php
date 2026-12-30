<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldBackup extends Command
{
    protected $signature = 'module:scaffold-backup {--path= : Directory containing manifest files} {--force : Overwrite existing backup files}';

    protected $description = 'Create backup copies of scaffold manifest files';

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

        $created = 0;
        $skipped = 0;

        foreach ($manifestFiles as $manifestFile) {
            $backupPath = $manifestFile.'.bak';

            if (File::exists($backupPath) && ! $this->option('force')) {
                $skipped++;

                continue;
            }

            File::copy($manifestFile, $backupPath);

            $created++;
        }

        $this->info('Created: '.$created.' | Skipped: '.$skipped);

        return self::SUCCESS;
    }
}
