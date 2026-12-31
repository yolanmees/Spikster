<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ModuleScaffoldDuplicate extends Command
{
    protected $signature = 'module:scaffold-duplicate {name : New package name} {--path= : Path to existing manifest JSON file}';

    protected $description = 'Duplicate a scaffold manifest file under a new slug';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '' || ! File::exists($path)) {
            $this->error('Manifest file not found: '.$path);

            return self::FAILURE;
        }

        $decoded = json_decode(File::get($path), true);

        if (! is_array($decoded)) {
            $this->error('Invalid JSON file.');

            return self::FAILURE;
        }

        $newSlug = Str::slug((string) $this->argument('name'));

        if ($newSlug === '') {
            $this->error('Package name cannot be empty.');

            return self::FAILURE;
        }

        $directory = dirname($path);
        $newPath = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$newSlug.'-manifest.json';

        if (File::exists($newPath)) {
            $this->error('Manifest already exists: '.$newPath);

            return self::FAILURE;
        }

        $copy = $decoded;

        if (array_key_exists('package_name', $copy)) {
            $copy['package_name'] = $newSlug;
        }

        if (array_key_exists('slug', $copy)) {
            $copy['slug'] = $newSlug;
        }

        File::put($newPath, json_encode($copy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        $this->info('Duplicated manifest to: '.$newPath);

        return self::SUCCESS;
    }
}
