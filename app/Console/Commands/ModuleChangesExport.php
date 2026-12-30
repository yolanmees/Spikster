<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleChangesExport extends Command
{
    protected $signature = 'module:changes-export {--against= : Path to snapshot JSON file} {--path= : Path to current catalog JSON file} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export changed slugs as JSON or CSV';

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

        $current = [];

        foreach ($decoded as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';
            $version = isset($entry['version']) ? (string) $entry['version'] : '';

            if ($slug !== '') {
                $current[$slug] = $version;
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

        foreach ($current as $slug => $version) {
            if (! isset($previous[$slug])) {
                $rows[] = ['slug' => $slug, 'change' => 'added', 'old' => '', 'new' => $version];
            } elseif ($previous[$slug] !== $version) {
                $rows[] = ['slug' => $slug, 'change' => 'changed', 'old' => $previous[$slug], 'new' => $version];
            }
        }

        foreach ($previous as $slug => $version) {
            if (! isset($current[$slug])) {
                $rows[] = ['slug' => $slug, 'change' => 'removed', 'old' => $version, 'new' => ''];
            }
        }

        usort($rows, fn ($a, $b) => strcmp($a['slug'], $b['slug']));

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['slug,change,old_version,new_version'];

            foreach ($rows as $row) {
                $lines[] = $row['slug'].','.$row['change'].','.$row['old'].','.$row['new'];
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
