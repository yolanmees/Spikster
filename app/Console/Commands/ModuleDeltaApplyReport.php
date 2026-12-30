<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleDeltaApplyReport extends Command
{
    protected $signature = 'module:delta-apply-report {--path= : Path to snapshot JSON file} {--export= : Path to exported delta file}';

    protected $description = 'Report delta-apply results against a snapshot';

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

        $added = 0;
        $removed = 0;
        $changed = 0;
        $mismatch = 0;
        $missing = 0;

        foreach ($export as $row) {
            $slug = isset($row['slug']) ? (string) $row['slug'] : '';
            $change = isset($row['change']) ? (string) $row['change'] : '';
            $new = isset($row['new']) ? (string) $row['new'] : '';

            if ($slug === '') {
                continue;
            }

            if ($change === 'removed') {
                if (! isset($indexed[$slug])) {
                    $removed++;
                } else {
                    $mismatch++;
                }
            } elseif ($change === 'added') {
                if (isset($indexed[$slug]) && ($new === '' || $indexed[$slug] === $new)) {
                    $added++;
                } else {
                    $mismatch++;
                }
            } elseif ($change === 'changed') {
                if (isset($indexed[$slug]) && ($new === '' || $indexed[$slug] === $new)) {
                    $changed++;
                } else {
                    $mismatch++;
                }
            }
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Added (applied)', $added],
                ['Removed (applied)', $removed],
                ['Changed (applied)', $changed],
                ['Mismatch', $mismatch],
                ['Missing', $missing],
                ['Total applied', $added + $removed + $changed],
            ]
        );

        return self::SUCCESS;
    }
}
