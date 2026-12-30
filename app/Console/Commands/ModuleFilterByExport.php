<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleFilterByExport extends Command
{
    protected $signature = 'module:filter-by-export {--path= : Path to catalog JSON file} {--group=category : Group field} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export filter-by results as JSON or CSV';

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

        $group = (string) $this->option('group');

        if ($group === '') {
            $group = 'category';
        }

        $counts = [];

        foreach ($decoded as $entry) {
            $value = isset($entry[$group]) ? (string) $entry[$group] : '(none)';

            if (! isset($counts[$value])) {
                $counts[$value] = 0;
            }

            $counts[$value]++;
        }

        arsort($counts);

        $rows = [];

        foreach ($counts as $value => $count) {
            $rows[] = ['value' => $value, 'count' => $count];
        }

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['value,count'];

            foreach ($rows as $row) {
                $lines[] = $row['value'].','.$row['count'];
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
