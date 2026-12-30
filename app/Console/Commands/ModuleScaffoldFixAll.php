<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldFixAll extends Command
{
    protected $signature = 'module:scaffold-fix-all {--path= : Directory containing manifest files} {--dry-run : Show fixes without writing}';

    protected $description = 'Apply scaffold fixes to all manifest files in a directory';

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

        $dryRun = (bool) $this->option('dry-run');

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            if (! is_array($decoded)) {
                $this->line(basename($manifestFile).': invalid JSON');

                continue;
            }

            $added = [];

            foreach ($defaults as $field => $value) {
                if (! array_key_exists($field, $decoded)) {
                    $decoded[$field] = $value;
                    $added[] = $field;
                }
            }

            if ($added === []) {
                $this->line(basename($manifestFile).': no fixes needed');

                continue;
            }

            $this->line(basename($manifestFile).': '.implode(', ', $added));

            if (! $dryRun) {
                File::put($manifestFile, json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
            }
        }

        if ($dryRun) {
            $this->info('Dry run. No changes written.');
        }

        return self::SUCCESS;
    }
}
