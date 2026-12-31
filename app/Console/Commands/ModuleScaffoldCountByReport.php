<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldCountByReport extends Command
{
    protected $signature = 'module:scaffold-count-by-report {--path= : Directory containing manifest files} {--group=category : Group field}';

    protected $description = 'Report scaffold count-by summary for a directory';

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

        $total = array_sum($counts);
        $distinct = count($counts);

        if ($total === 0) {
            $this->info('No manifests found.');

            return self::SUCCESS;
        }

        arsort($counts);

        $largestGroup = array_key_first($counts);
        $largestCount = $counts[$largestGroup];
        $percentage = (int) round(($largestCount / $total) * 100);

        $this->info('Total manifests: '.$total);
        $this->info('Distinct groups: '.$distinct);
        $this->info('Largest group: '.$largestGroup.' ('.$largestCount.', '.$percentage.'%)');

        return self::SUCCESS;
    }
}
