<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleDeltaListBy extends Command
{
    protected $signature = 'module:delta-list-by {--against= : Path to snapshot JSON file} {--path= : Path to current catalog JSON file}';

    protected $description = 'List version-changed slugs per group';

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
            $group = isset($entry['category']) ? (string) $entry['category'] : '(none)';
            $version = isset($entry['version']) ? (string) $entry['version'] : '';

            if ($slug !== '') {
                $current[$slug] = ['group' => $group, 'version' => $version];
            }
        }

        $previous = [];

        foreach ($snapshot as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';
            $group = isset($entry['category']) ? (string) $entry['category'] : '(none)';
            $version = isset($entry['version']) ? (string) $entry['version'] : '';

            if ($slug !== '') {
                $previous[$slug] = ['group' => $group, 'version' => $version];
            }
        }

        $rows = [];

        foreach ($current as $slug => $info) {
            if (isset($previous[$slug]) && $previous[$slug]['version'] !== $info['version']) {
                $rows[] = [$info['group'], $slug, $previous[$slug]['version'], $info['version']];
            }
        }

        usort($rows, fn ($a, $b) => $a[0] === $b[0] ? strcmp($a[1], $b[1]) : strcmp($a[0], $b[0]));

        $this->table(['Group', 'Slug', 'Old version', 'New version'], $rows);

        return self::SUCCESS;
    }
}
