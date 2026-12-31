<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ModuleScaffoldCount extends Command
{
    protected $signature = 'module:scaffold-count {--path= : Directory containing manifest files} {--valid : Count only valid manifests} {--invalid : Count only invalid manifests}';

    protected $description = 'Count scaffold manifest files in a directory';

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

        $count = 0;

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

            if ($this->option('valid') && ! $isValid) {
                continue;
            }

            if ($this->option('invalid') && $isValid) {
                continue;
            }

            $count++;
        }

        $this->line((string) $count);

        return self::SUCCESS;
    }
}
