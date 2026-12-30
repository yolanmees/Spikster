<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldFix extends Command
{
    protected $signature = 'module:scaffold-fix {--path= : Path to manifest JSON file} {--dry-run : Show fixes without writing}';

    protected $description = 'Fill missing scaffold fields with default values';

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

        $defaults = [
            'package_name' => null,
            'display_name' => null,
            'description' => '',
            'author' => '',
            'version' => '1.0.0',
            'category' => '',
            'license_type' => 'free',
            'repository_url' => null,
            'documentation_url' => null,
            'demo_url' => null,
            'compatibility' => [],
        ];

        $added = [];

        foreach ($defaults as $field => $value) {
            if (! array_key_exists($field, $decoded)) {
                $decoded[$field] = $value;
                $added[] = $field;
            }
        }

        if ($added === []) {
            $this->info('No fixes needed.');

            return self::SUCCESS;
        }

        $this->table(['Added field'], array_map(static fn (string $field): array => [$field], $added));

        if ($this->option('dry-run')) {
            $this->info('Dry run. No changes written.');

            return self::SUCCESS;
        }

        File::put($path, json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        $this->info('Applied '.count($added).' fix(es) to '.$path);

        return self::SUCCESS;
    }
}
