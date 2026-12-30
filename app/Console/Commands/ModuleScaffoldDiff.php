<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldDiff extends Command
{
    protected $signature = 'module:scaffold-diff {--path= : Path to manifest JSON file}';

    protected $description = 'Compare a manifest JSON file against the expected scaffold field structure';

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

        $actual = array_keys($decoded);

        $missing = array_values(array_diff($expected, $actual));
        $extra = array_values(array_diff($actual, $expected));

        $this->table(['Type', 'Field'], array_merge(
            array_map(fn (string $field): array => ['missing', $field], $missing),
            array_map(fn (string $field): array => ['extra', $field], $extra)
        ));

        $this->info('Missing: '.count($missing).' | Extra: '.count($extra));

        return self::SUCCESS;
    }
}
