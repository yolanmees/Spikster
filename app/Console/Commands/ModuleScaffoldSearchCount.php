<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldSearchCount extends Command
{
    protected $signature = 'module:scaffold-search-count {term : Search term} {--path= : Directory containing manifest files}';

    protected $description = 'Count scaffold manifest hits for a search term';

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

        $fields = ['slug', 'package_name', 'display_name', 'name', 'description'];
        $hits = 0;

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            if (! is_array($decoded)) {
                continue;
            }

            foreach ($fields as $field) {
                if (isset($decoded[$field]) && is_scalar($decoded[$field])) {
                    if (str_contains(strtolower((string) $decoded[$field]), $term)) {
                        $hits++;

                        break;
                    }
                }
            }
        }

        $this->line((string) $hits);

        return self::SUCCESS;
    }
}
