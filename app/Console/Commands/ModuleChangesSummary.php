<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleChangesSummary extends Command
{
    protected $signature = 'module:changes-summary {--against= : Path to snapshot JSON file} {--path= : Path to current catalog JSON file}';

    protected $description = 'Summarize catalog changes against a snapshot';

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

        $added = 0;
        $removed = 0;
        $changed = 0;

        foreach ($current as $slug => $version) {
            if (! isset($previous[$slug])) {
                $added++;
            } elseif ($previous[$slug] !== $version) {
                $changed++;
            }
        }

        foreach ($previous as $slug => $version) {
            if (! isset($current[$slug])) {
                $removed++;
            }
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Added', $added],
                ['Removed', $removed],
                ['Changed', $changed],
                ['Total changed', $added + $removed + $changed],
            ]
        );

        return self::SUCCESS;
    }
}
