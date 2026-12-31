<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldSearch extends Command
{
    protected $signature = 'module:scaffold-search {term : Search term} {--path= : Directory containing manifest files}';

    protected $description = 'Search scaffold manifest files by slug, name or description';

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

        $matches = [];

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            if (! is_array($decoded)) {
                continue;
            }

            $haystack = '';

            foreach (['slug', 'package_name', 'display_name', 'name', 'description'] as $field) {
                if (isset($decoded[$field]) && is_scalar($decoded[$field])) {
                    $haystack .= ' '.strtolower((string) $decoded[$field]);
                }
            }

            if (str_contains($haystack, $term)) {
                $matches[] = basename($manifestFile);
            }
        }

        if (empty($matches)) {
            $this->info('No matches found.');

            return self::SUCCESS;
        }

        foreach ($matches as $match) {
            $this->line($match);
        }

        $this->info('Total matches: '.count($matches));

        return self::SUCCESS;
    }
}
