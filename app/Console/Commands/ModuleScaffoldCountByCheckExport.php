<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldCountByCheckExport extends Command
{
    protected $signature = 'module:scaffold-count-by-check-export {--path= : Directory containing manifest files} {--group=category : Group field} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export scaffold count-by check result as JSON or CSV';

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

        $valid = in_array($group, self::ALLOWED, true);

        $files = File::files($path);

        $manifestFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '-manifest.json')) {
                $manifestFiles[] = $file->getPathname();
            }
        }

        $groups = [];

        if ($valid) {
            foreach ($manifestFiles as $manifestFile) {
                $decoded = json_decode(File::get($manifestFile), true);

                if (! is_array($decoded)) {
                    continue;
                }

                $value = $decoded[$group] ?? null;

                $key = (is_scalar($value) && trim((string) $value) !== '') ? trim((string) $value) : 'unknown';

                if (! isset($groups[$key])) {
                    $groups[$key] = true;
                }
            }
        }

        $payload = [
            'group' => $group,
            'valid' => $valid,
            'groups' => count($groups),
        ];

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['group,valid,groups'];
            $lines[] = $group.','.(($valid) ? 'true' : 'false').','.count($groups);

            $output = implode("\n", $lines)."\n";
        } else {
            $output = json_encode($payload, JSON_PRETTY_PRINT);
        }

        $outPath = (string) $this->option('out');

        if ($outPath !== '') {
            File::put($outPath, (string) $output);

            $this->info('Export written to '.$outPath);
        } else {
            $this->line((string) $output);
        }

        return self::SUCCESS;
    }
}
