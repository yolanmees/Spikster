<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSealPrune extends Command
{
    protected $signature = 'module:seal-prune {--path= : Directory containing seal sidecars} {--write : Delete orphan seal sidecars}';

    protected $description = 'Prune orphan seal sidecars';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/seals');
        }

        if (! File::isDirectory($path)) {
            $this->error('Seal directory not found: '.$path);

            return self::FAILURE;
        }

        $files = File::files($path);

        $sealFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.seal.json')) {
                $sealFiles[] = $file->getPathname();
            }
        }

        $write = (bool) $this->option('write');

        $orphans = [];
        $rows = [];

        foreach ($sealFiles as $sealFile) {
            $base = substr($sealFile, 0, -strlen('.seal.json'));

            $catalogExists = File::exists($base) || File::exists($base.'.catalog');

            if ($catalogExists) {
                continue;
            }

            $orphans[] = $sealFile;

            if ($write) {
                File::delete($sealFile);
                $rows[] = [basename($sealFile), 'deleted'];
            } else {
                $rows[] = [basename($sealFile), 'orphan'];
            }
        }

        if (empty($rows)) {
            $this->info('No orphan seals found.');

            return self::SUCCESS;
        }

        $this->table(['Seal', 'Status'], $rows);
        $this->info('Orphan seals: '.count($orphans));

        if (! $write && ! empty($orphans)) {
            $this->warn('Run with --write to delete orphan seals.');
        }

        return self::SUCCESS;
    }
}
