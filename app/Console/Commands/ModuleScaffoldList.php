<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ModuleScaffoldList extends Command
{
    protected $signature = 'module:scaffold-list {--path= : Directory containing manifest files}';

    protected $description = 'List scaffold manifest files in a directory with validity status';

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

        $rows = [];
        $valid = 0;
        $invalid = 0;

        $required = ['package_name', 'display_name', 'description', 'author', 'version', 'category', 'license_type'];

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            $isValid = true;

            if (! is_array($decoded)) {
                $isValid = false;
            } else {
                foreach ($required as $field) {
                    if (! isset($decoded[$field]) || (is_string($decoded[$field]) && trim($decoded[$field]) === '')) {
                        $isValid = false;
                        break;
                    }
                }

                if ($isValid && isset($decoded['package_name'])) {
                    $slug = (string) $decoded['package_name'];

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

            $rows[] = [
                basename($manifestFile),
                $isValid ? 'valid' : 'invalid',
            ];
        }

        $this->table(['File', 'Status'], $rows);
        $this->info('Valid: '.$valid.' | Invalid: '.$invalid.' | Total: '.count($rows));

        return self::SUCCESS;
    }
}
