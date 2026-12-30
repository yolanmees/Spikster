<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleDeltaImportCheck extends Command
{
    protected $signature = 'module:delta-import-check {--export= : Path to exported delta file} {--format= : Format (json or csv)}';

    protected $description = 'Validate an exported delta file before apply';

    public function handle(): int
    {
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

            $header = str_getcsv((string) array_shift($lines));

            foreach ($lines as $line) {
                $cols = str_getcsv((string) $line);
                $row = [];

                foreach ($header as $i => $name) {
                    $row[$name] = $cols[$i] ?? '';
                }

                $rows[] = $row;
            }
        } else {
            $decoded = json_decode(File::get($exportPath), true);

            if (! is_array($decoded)) {
                $this->error('Invalid export file.');

                return self::FAILURE;
            }

            $rows = $decoded;
        }

        $required = ['slug', 'change', 'old', 'new'];

        // For JSON exports from delta-export, keys are slug, old, new (no change). Accept both.
        $valid = 0;
        $invalid = 0;
        $problems = [];
        $seen = [];

        foreach ($rows as $row) {
            $slug = isset($row['slug']) ? (string) $row['slug'] : '';
            $reasons = [];

            if ($slug === '') {
                $reasons[] = 'missing slug';
            } elseif (isset($seen[$slug])) {
                $reasons[] = 'duplicate slug';
            }

            $seen[$slug] = true;

            if (isset($row['old']) && $row['old'] !== '' && $row['old'] !== '-') {
                if (! preg_match('/^\d+(\.\d+)*$/', (string) $row['old'])) {
                    $reasons[] = 'invalid old version';
                }
            }

            if (isset($row['new']) && $row['new'] !== '' && $row['new'] !== '-') {
                if (! preg_match('/^\d+(\.\d+)*$/', (string) $row['new'])) {
                    $reasons[] = 'invalid new version';
                }
            }

            if (! empty($reasons)) {
                $invalid++;
                $problems[] = $slug.': '.implode(', ', $reasons);
            } else {
                $valid++;
            }
        }

        $this->info('Valid: '.$valid.' | Invalid: '.$invalid);

        if (! empty($problems)) {
            $this->warn('Problems:');

            foreach ($problems as $problem) {
                $this->line('  - '.$problem);
            }
        }

        return self::SUCCESS;
    }
}
