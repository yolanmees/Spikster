<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ModuleScaffoldCheck extends Command
{
    protected $signature = 'module:scaffold-check {--path= : Path to manifest JSON file}';

    protected $description = 'Validate a scaffolded manifest JSON file';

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

        $required = ['package_name', 'display_name', 'description', 'author', 'version', 'category', 'license_type'];

        $errors = 0;
        $warnings = 0;
        $messages = [];

        foreach ($required as $field) {
            if (! isset($decoded[$field]) || (is_string($decoded[$field]) && trim($decoded[$field]) === '')) {
                $errors++;
                $messages[] = 'Missing required field: '.$field;
            }
        }

        // slug notation check
        if (isset($decoded['package_name'])) {
            $slug = (string) $decoded['package_name'];

            if ($slug !== Str::slug($slug)) {
                $errors++;
                $messages[] = 'package_name is not a valid slug: '.$slug;
            }
        }

        // version format
        if (isset($decoded['version']) && ! preg_match('/^\d+\.\d+\.\d+$/', (string) $decoded['version'])) {
            $warnings++;
            $messages[] = 'version does not follow semver: '.$decoded['version'];
        }

        // license_type
        if (isset($decoded['license_type'])) {
            $allowed = ['free', 'paid', 'freemium'];

            if (! in_array((string) $decoded['license_type'], $allowed, true)) {
                $warnings++;
                $messages[] = 'license_type not in allowed list: '.$decoded['license_type'];
            }
        }

        // compatibility
        if (isset($decoded['compatibility']) && ! is_array($decoded['compatibility'])) {
            $errors++;
            $messages[] = 'compatibility must be an array';
        }

        $this->info('Errors: '.$errors.' | Warnings: '.$warnings);

        foreach ($messages as $msg) {
            $this->line('  - '.$msg);
        }

        if ($errors > 0) {
            $this->error('Scaffold check failed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
