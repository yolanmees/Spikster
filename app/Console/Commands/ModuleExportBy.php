<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleExportBy extends Command
{
    protected $signature = 'module:export-by {--group=category : Group field} {--format=json : Output format (json or csv)} {--out= : Output file path} {--path= : Path to catalog JSON file}';

    protected $description = 'Export per-group counts as JSON or CSV';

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

        $counts = [];

        foreach ($decoded as $entry) {
            $groupValue = isset($entry[$groupField]) ? (string) $entry[$groupField] : '(none)';

            if (! isset($counts[$groupValue])) {
                $counts[$groupValue] = 0;
            }

            $counts[$groupValue]++;
        }

        $rows = [];

        foreach ($counts as $group => $count) {
            $rows[] = ['group' => $group, 'count' => $count];
        }

        usort($rows, fn ($a, $b) => strcmp($a['group'], $b['group']));

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['group,count'];

            foreach ($rows as $row) {
                $lines[] = $row['group'].','.$row['count'];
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
