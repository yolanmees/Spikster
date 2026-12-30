<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleDeltaCheck extends Command
{
    protected $signature = 'module:delta-check {--export= : Path to exported delta file} {--path= : Path to current catalog JSON file} {--format= : Format (json or csv)}';

    protected $description = 'Verify an exported delta against the current catalog';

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

        $current = [];

        foreach ($decoded as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';
            $version = isset($entry['version']) ? (string) $entry['version'] : '';

            if ($slug !== '') {
                $current[$slug] = $version;
            }
        }

        $exportPath = (string) $this->option('export');

        if ($exportPath === '' || ! File::exists($exportPath)) {
            $this->error('Export file not found: '.$exportPath);

            return self::FAILURE;
        }

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = str_ends_with($exportPath, '.csv') ? 'csv' : 'json';
        }

        $rows = [];

        if ($format === 'csv') {
            $lines = file($exportPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

            if ($lines === false) {
                $this->error('Cannot read export file.');

                return self::FAILURE;
            }

            // skip header
            array_shift($lines);

            foreach ($lines as $line) {
                $cols = str_getcsv($line);

                if (count($cols) < 2) {
                    continue;
                }

                $rows[] = [
                    'slug' => $cols[0],
                    'old' => $cols[1] ?? '',
                    'new' => $cols[2] ?? '',
                ];
            }
        } else {
            $decodedExport = json_decode(File::get($exportPath), true);

            if (! is_array($decodedExport)) {
                $this->error('Invalid export file.');

                return self::FAILURE;
            }

            foreach ($decodedExport as $entry) {
                $rows[] = [
                    'slug' => isset($entry['slug']) ? (string) $entry['slug'] : '',
                    'old' => isset($entry['old']) ? (string) $entry['old'] : '',
                    'new' => isset($entry['new']) ? (string) $entry['new'] : '',
                ];
            }
        }

        $ok = 0;
        $mismatch = 0;
        $unknown = 0;
        $out = [];

        foreach ($rows as $row) {
            $slug = $row['slug'];

            if (! isset($current[$slug])) {
                $unknown++;
                $out[] = [$slug, 'unknown slug'];

                continue;
            }

            if ($row['new'] !== '' && $current[$slug] === $row['new']) {
                $ok++;
                $out[] = [$slug, 'ok'];
            } else {
                $mismatch++;
                $out[] = [$slug, 'mismatch (current: '.$current[$slug].')'];
            }
        }

        $this->table(['Slug', 'Status'], $out);
        $this->info('OK: '.$ok.' | Mismatch: '.$mismatch.' | Unknown: '.$unknown);

        return self::SUCCESS;
    }
}
