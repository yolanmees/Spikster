<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleChangesBy extends Command
{
    protected $signature = 'module:changes-by {--against= : Path to snapshot JSON file} {--path= : Path to current catalog JSON file}';

    protected $description = 'Count changes per group against a snapshot';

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

        /** @var array<string, array{added: int, removed: int, changed: int}> $groups */
        $groups = [];

        foreach (array_merge(array_keys($current), array_keys($previous)) as $slug) {
            $group = isset($current[$slug]) ? $current[$slug]['group'] : (isset($previous[$slug]) ? $previous[$slug]['group'] : '(none)');

            if (! isset($groups[$group])) {
                $groups[$group] = ['added' => 0, 'removed' => 0, 'changed' => 0];
            }
        }

        foreach ($current as $slug => $info) {
            if (! isset($previous[$slug])) {
                $groups[$info['group']]['added'] = ($groups[$info['group']]['added'] ?? 0) + 1;
            } elseif ($previous[$slug]['version'] !== $info['version']) {
                $groups[$info['group']]['changed'] = ($groups[$info['group']]['changed'] ?? 0) + 1;
            }
        }

        foreach ($previous as $slug => $info) {
            if (! isset($current[$slug])) {
                $groups[$info['group']]['removed'] = ($groups[$info['group']]['removed'] ?? 0) + 1;
            }
        }

        $rows = [];

        foreach ($groups as $name => $counts) {
            $rows[] = [$name, $counts['added'] ?? 0, $counts['removed'] ?? 0, $counts['changed'] ?? 0];
        }

        $this->table(['Group', 'Added', 'Removed', 'Changed'], $rows);

        return self::SUCCESS;
    }
}
