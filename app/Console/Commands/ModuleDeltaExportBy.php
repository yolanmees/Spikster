<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleDeltaExportBy extends Command
{
    protected $signature = 'module:delta-export-by {--against= : Path to snapshot JSON file} {--group=category : Group field} {--format=json : Output format (json or csv)} {--out= : Output file path} {--path= : Path to current catalog JSON file}';

    protected $description = 'Export version-changed slugs per group as JSON or CSV';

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

        $against = (string) $this->option('against');

        if ($against === '' || ! File::exists($against)) {
            $this->error('Snapshot file not found: '.$against);

            return self::FAILURE;
        }

        $snapshot = json_decode(File::get($against), true);

        if (! is_array($snapshot)) {
            $this->error('Invalid snapshot file.');

            return self::FAILURE;
        }

        $groupField = (string) $this->option('group');

        if ($groupField === '') {
            $groupField = 'category';
        }

        $current = [];

        foreach ($decoded as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';
            $group = isset($entry[$groupField]) ? (string) $entry[$groupField] : '(none)';
            $version = isset($entry['version']) ? (string) $entry['version'] : '';

            if ($slug !== '') {
                $current[$slug] = ['group' => $group, 'version' => $version];
            }
        }

        $previous = [];

        foreach ($snapshot as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';
            $version = isset($entry['version']) ? (string) $entry['version'] : '';

            if ($slug !== '') {
                $previous[$slug] = $version;
            }
        }

        $rows = [];

        foreach ($current as $slug => $info) {
            if (isset($previous[$slug]) && $previous[$slug] !== $info['version']) {
                $rows[] = [
                    'slug' => $slug,
                    'group' => $info['group'],
                    'old' => $previous[$slug],
                    'new' => $info['version'],
                ];
            }
        }

        usort($rows, fn ($a, $b) => strcmp($a['slug'], $b['slug']));

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['slug,group,old_version,new_version'];

            foreach ($rows as $row) {
                $lines[] = $row['slug'].','.$row['group'].','.$row['old'].','.$row['new'];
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
