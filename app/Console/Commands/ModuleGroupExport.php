<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleGroupExport extends Command
{
    protected $signature = 'module:group-export {--group=category : Group field} {--format=json : Output format (json or csv)} {--out= : Output file path} {--path= : Path to catalog JSON file}';

    protected $description = 'Export catalog entries grouped by a field';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/catalog.json');
        }

        if (! File::exists($path)) {
            $this->error('Catalog file not found: '.$path);

            return self::FAILURE;
        }

        $decoded = json_decode(File::get($path), true);

        if (! is_array($decoded)) {
            $this->error('Invalid catalog file.');

            return self::FAILURE;
        }

        $groupField = (string) $this->option('group');

        if ($groupField === '') {
            $groupField = 'category';
        }

        // validate field exists
        $fieldExists = false;

        foreach ($decoded as $entry) {
            if (isset($entry[$groupField])) {
                $fieldExists = true;
                break;
            }
        }

        if (! $fieldExists) {
            $this->error('Unknown group field: '.$groupField);

            return self::FAILURE;
        }

        $rows = [];

        foreach ($decoded as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';
            $groupValue = isset($entry[$groupField]) ? (string) $entry[$groupField] : '(none)';

            $rows[] = ['slug' => $slug, 'group' => $groupValue];
        }

        usort($rows, fn ($a, $b) => strcmp($a['group'], $b['group']) ?: strcmp($a['slug'], $b['slug']));

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['slug,group'];

            foreach ($rows as $row) {
                $lines[] = $row['slug'].','.$row['group'];
            }

            $output = implode("\n", $lines)."\n";
        } else {
            $output = json_encode($rows, JSON_PRETTY_PRINT);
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
