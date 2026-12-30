<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleDeltaBy extends Command
{
    protected $signature = 'module:delta-by {--against= : Path to snapshot JSON file} {--path= : Path to current catalog JSON file}';

    protected $description = 'Count version changes per group against a snapshot';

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

        /** @var array<string, int> $groups */
        $groups = [];

        foreach (array_merge(array_keys($current), array_keys($previous)) as $slug) {
            $group = isset($current[$slug]) ? $current[$slug]['group'] : (isset($previous[$slug]) ? $previous[$slug]['group'] : '(none)');

            if (! isset($groups[$group])) {
                $groups[$group] = 0;
            }
        }

        foreach ($current as $slug => $info) {
            if (isset($previous[$slug]) && $previous[$slug]['version'] !== $info['version']) {
                $groups[$info['group']] = ($groups[$info['group']] ?? 0) + 1;
            }
        }

        $rows = [];

        foreach ($groups as $name => $count) {
            $rows[] = [$name, $count];
        }

        $this->table(['Group', 'Version changed'], $rows);

        return self::SUCCESS;
    }
}
