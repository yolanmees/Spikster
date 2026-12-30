<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleCatalogDiff extends Command
{
    protected $signature = 'module:catalog-diff {--path= : Path to current catalog JSON file} {--against= : Path to snapshot JSON file}';

    protected $description = 'Diff current catalog against a snapshot';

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

        $added = [];
        $removed = [];
        $changed = [];

        foreach ($current as $slug => $version) {
            if (! isset($previous[$slug])) {
                $added[] = $slug.' ('.$version.')';
            } elseif ($previous[$slug] !== $version) {
                $changed[] = $slug.': '.$previous[$slug].' -> '.$version;
            }
        }

        foreach ($previous as $slug => $version) {
            if (! isset($current[$slug])) {
                $removed[] = $slug.' ('.$version.')';
            }
        }

        $this->info('Added:');

        foreach ($added as $line) {
            $this->line('  + '.$line);
        }

        $this->info('Removed:');

        foreach ($removed as $line) {
            $this->line('  - '.$line);
        }

        $this->info('Changed:');

        foreach ($changed as $line) {
            $this->line('  ~ '.$line);
        }

        $this->info('Totals: added '.count($added).', removed '.count($removed).', changed '.count($changed));

        return self::SUCCESS;
    }
}
