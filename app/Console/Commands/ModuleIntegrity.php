<?php

namespace App\Console\Commands;

use App\Models\Module;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleIntegrity extends Command
{
    protected $signature = 'module:integrity {--path= : Optional directory to hash}';

    protected $description = 'Print sha256 hashes for installed module files (read only)';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path !== '' && ! File::isDirectory($path)) {
            $this->error('Directory not found.');

            return self::FAILURE;
        }

        $modules = Module::query()
            ->where('is_installed', true)
            ->orderBy('name')
            ->get();

        if ($modules->isEmpty() && $path === '') {
            $this->info('No installed modules found.');

            return self::SUCCESS;
        }

        $targets = [];

        if ($path !== '') {
            $targets[] = ['name' => basename($path), 'path' => $path];
        } else {
            foreach ($modules as $module) {
                $candidate = base_path('Modules/'.str_replace(' ', '', (string) $module->name));
                if (File::isDirectory($candidate)) {
                    $targets[] = ['name' => $module->name, 'path' => $candidate];
                }
            }
        }

        if (empty($targets)) {
            $this->info('No module directories found.');

            return self::SUCCESS;
        }

        foreach ($targets as $target) {
            $this->info('Module: '.$target['name']);
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($target['path'], \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            $rows = [];

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->isReadable()) {
                    $rows[] = [
                        str_replace($target['path'].'/', '', $file->getPathname()),
                        hash_file('sha256', $file->getPathname()),
                    ];
                }
            }

            $this->table(['File', 'SHA256'], $rows);
        }

        return self::SUCCESS;
    }
}
