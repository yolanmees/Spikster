<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleDeltaApplyCheck extends Command
{
    protected $signature = 'module:delta-apply-check {--path= : Path to snapshot JSON file} {--export= : Path to exported delta file}';

    protected $description = 'Verify a snapshot against an applied delta export';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '' || ! File::exists($path)) {
            $this->error('Snapshot file not found: '.$path);

            return self::FAILURE;
        }

        $snapshot = json_decode(File::get($path), true);

        if (! is_array($snapshot)) {
            $this->error('Invalid snapshot file.');

            return self::FAILURE;
        }

        $exportPath = (string) $this->option('export');

        if ($exportPath === '' || ! File::exists($exportPath)) {
            $this->error('Export file not found: '.$exportPath);

            return self::FAILURE;
        }

        $export = json_decode(File::get($exportPath), true);

        if (! is_array($export)) {
            $this->error('Invalid export file.');

            return self::FAILURE;
        }

        $indexed = [];

        foreach ($snapshot as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';

            if ($slug !== '') {
                $indexed[$slug] = isset($entry['version']) ? (string) $entry['version'] : '';
            }
        }

        $applied = 0;
        $missing = 0;
        $mismatch = 0;
        $rows = [];

        foreach ($export as $row) {
            $slug = isset($row['slug']) ? (string) $row['slug'] : '';
            $change = isset($row['change']) ? (string) $row['change'] : '';
            $new = isset($row['new']) ? (string) $row['new'] : '';

            if ($slug === '') {
                continue;
            }

            if ($change === 'removed') {
                if (! isset($indexed[$slug])) {
                    $applied++;
                    $rows[] = [$slug, 'applied (removed)'];
                } else {
                    $mismatch++;
                    $rows[] = [$slug, 'mismatch (still present)'];
                }

                continue;
            }

            if (! isset($indexed[$slug])) {
                $missing++;
                $rows[] = [$slug, 'missing'];

                continue;
            }

            if ($new !== '' && $indexed[$slug] === $new) {
                $applied++;
                $rows[] = [$slug, 'applied'];
            } else {
                $mismatch++;
                $rows[] = [$slug, 'mismatch (expected '.$new.', got '.$indexed[$slug].')'];
            }
        }

        $this->table(['Slug', 'Status'], $rows);
        $this->info('Applied: '.$applied.' | Mismatch: '.$mismatch.' | Missing: '.$missing);

        return self::SUCCESS;
    }
}
