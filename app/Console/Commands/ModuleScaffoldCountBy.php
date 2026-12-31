<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldCountBy extends Command
{
    protected $signature = 'module:scaffold-count-by {--path= : Directory containing manifest files} {--group=category : Group field}';

    protected $description = 'Count scaffold manifests grouped by a field';

    private const ALLOWED = [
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
    ];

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

        $group = (string) $this->option('group');

        if ($group === '') {
            $group = 'category';
        }

        if (! in_array($group, self::ALLOWED, true)) {
            $this->error(sprintf('Unknown field "%s". Use %s.', $group, implode(', ', self::ALLOWED)));

            return self::FAILURE;
        }

        $files = File::files($path);

        $manifestFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '-manifest.json')) {
                $manifestFiles[] = $file->getPathname();
            }
        }

        sort($manifestFiles);

        $counts = [];

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            if (! is_array($decoded)) {
                continue;
            }

            $value = $decoded[$group] ?? null;

            $key = (is_scalar($value) && trim((string) $value) !== '') ? trim((string) $value) : 'unknown';

            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        if (empty($counts)) {
            $this->info('No manifests found.');

            return self::SUCCESS;
        }

        arsort($counts);

        $rows = [];

        foreach ($counts as $value => $count) {
            $rows[] = [$value, $count];
        }

        $this->table([ucfirst($group), 'Manifests'], $rows);

        return self::SUCCESS;
    }
}
