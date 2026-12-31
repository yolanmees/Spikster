<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldSearchExport extends Command
{
    protected $signature = 'module:scaffold-search-export {term : Search term} {--path= : Directory containing manifest files} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export scaffold search results as JSON or CSV';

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

        $rows = [];

        $fields = ['slug', 'package_name', 'display_name', 'name', 'description'];

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            if (! is_array($decoded)) {
                continue;
            }

            $matchedField = null;

            foreach ($fields as $field) {
                if (isset($decoded[$field]) && is_scalar($decoded[$field])) {
                    if (str_contains(strtolower((string) $decoded[$field]), $term)) {
                        $matchedField = $field;

                        break;
                    }
                }
            }

            if ($matchedField === null) {
                continue;
            }

            $slug = isset($decoded['package_name']) ? (string) $decoded['package_name'] : basename($manifestFile, '-manifest.json');

            $rows[] = ['slug' => $slug, 'matched_field' => $matchedField];
        }

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['slug,matched_field'];

            foreach ($rows as $row) {
                $lines[] = $row['slug'].','.$row['matched_field'];
            }

            $output = implode("\n", $lines)."\n";
        } else {
            $output = json_encode($rows, JSON_PRETTY_PRINT);
        }

        $outPath = (string) $this->option('out');

        if ($outPath !== '') {
            File::put($outPath, (string) $output);

            $this->info('Export written to '.$outPath);
        } else {
            $this->line((string) $output);
        }

        return self::SUCCESS;
    }
}
