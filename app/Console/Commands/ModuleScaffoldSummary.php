<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ModuleScaffoldSummary extends Command
{
    protected $signature = 'module:scaffold-summary {--path= : Directory containing manifest files}';

    protected $description = 'Summarize scaffold manifest files in a directory';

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

        $required = ['package_name', 'display_name', 'description', 'author', 'version', 'category', 'license_type'];

        $total = count($manifestFiles);
        $valid = 0;
        $invalid = 0;
        $missingCounts = [];

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            $isValid = true;

            if (! is_array($decoded)) {
                $isValid = false;
            } else {
                foreach ($required as $field) {
                    if (! isset($decoded[$field]) || (is_string($decoded[$field]) && trim($decoded[$field]) === '')) {
                        $isValid = false;
                        $missingCounts[$field] = ($missingCounts[$field] ?? 0) + 1;
                    }
                }

                $packageName = $decoded['package_name'] ?? null;

                if ($isValid && is_string($packageName)) {
                    $slug = $packageName;

                    if ($slug !== Str::slug($slug)) {
                        $isValid = false;
                    }
                }

                if ($isValid && isset($decoded['compatibility']) && ! is_array($decoded['compatibility'])) {
                    $isValid = false;
                }
            }

            if ($isValid) {
                $valid++;
            } else {
                $invalid++;
            }
        }

        $this->info('Manifests: '.$total);
        $this->info('Valid: '.$valid.' | Invalid: '.$invalid);

        if (! empty($missingCounts)) {
            arsort($missingCounts);

            $rows = [];

            foreach ($missingCounts as $field => $count) {
                $rows[] = [$field, $count];
            }

            $this->table(['Missing field', 'Count'], $rows);
        }

        return self::SUCCESS;
    }
}
