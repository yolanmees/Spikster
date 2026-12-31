<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldSearchCheck extends Command
{
    protected $signature = 'module:scaffold-search-check {term : Search term} {--path= : Directory containing manifest files}';

    protected $description = 'Validate that a scaffold search returns at least one hit';

    public function handle(): int
    {
        $term = trim((string) $this->argument('term'));

        if ($term === '') {
            $this->error('Search term cannot be empty.');

            return self::FAILURE;
        }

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

        $needle = strtolower($term);
        $hits = 0;

        $fields = ['slug', 'package_name', 'display_name', 'name', 'description'];

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            if (! is_array($decoded)) {
                continue;
            }

            foreach ($fields as $field) {
                if (isset($decoded[$field]) && is_scalar($decoded[$field])) {
                    if (str_contains(strtolower((string) $decoded[$field]), $needle)) {
                        $hits++;

                        break;
                    }
                }
            }
        }

        $this->info('Hits: '.$hits);

        if ($hits === 0) {
            $this->error('No matching manifests found.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
