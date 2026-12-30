<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ModuleScaffoldReport extends Command
{
    protected $signature = 'module:scaffold-report {--path= : Path to manifest JSON file}';

    protected $description = 'Report scaffold manifest field presence';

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

        $expected = [
            'package_name',
            'display_name',
            'description',
            'author',
            'version',
            'category',
            'license_type',
            'repository_url',
            'documentation_url',
            'demo_url',
            'compatibility',
        ];

        $present = 0;
        $missing = 0;
        $rows = [];

        foreach ($expected as $field) {
            $isPresent = array_key_exists($field, $decoded);

            if ($isPresent) {
                $present++;
            } else {
                $missing++;
            }

            $rows[] = [$field, $isPresent ? 'present' : 'missing'];
        }

        $slugStatus = 'n/a';

        if (isset($decoded['package_name'])) {
            $slug = (string) $decoded['package_name'];
            $slugStatus = $slug === Str::slug($slug) ? 'valid' : 'invalid';
        }

        $this->table(['Field', 'Status'], $rows);
        $this->info('Present: '.$present.' | Missing: '.$missing);
        $this->info('Slug notation: '.$slugStatus);

        return self::SUCCESS;
    }
}
