<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldSearchReport extends Command
{
    protected $signature = 'module:scaffold-search-report {term : Search term} {--path= : Directory containing manifest files}';

    protected $description = 'Report scaffold search hit counts by field';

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

        $term = strtolower((string) $this->argument('term'));

        $files = File::files($path);

        $manifestFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '-manifest.json')) {
                $manifestFiles[] = $file->getPathname();
            }
        }

        sort($manifestFiles);

        $fields = ['slug', 'package_name', 'display_name', 'name', 'description'];
        $fieldCounts = array_fill_keys($fields, 0);
        $total = count($manifestFiles);
        $hits = 0;

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            if (! is_array($decoded)) {
                continue;
            }

            $matched = false;

            foreach ($fields as $field) {
                if (isset($decoded[$field]) && is_scalar($decoded[$field])) {
                    if (str_contains(strtolower((string) $decoded[$field]), $term)) {
                        $fieldCounts[$field]++;
                        $matched = true;
                    }
                }
            }

            if ($matched) {
                $hits++;
            }
        }

        $this->info('Scanned: '.$total);
        $this->info('Hits: '.$hits);

        $rows = [];

        foreach ($fields as $field) {
            $rows[] = [$field, $fieldCounts[$field]];
        }

        $this->table(['Field', 'Hits'], $rows);

        return self::SUCCESS;
    }
}
