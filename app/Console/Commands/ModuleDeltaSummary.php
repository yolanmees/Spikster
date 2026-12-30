<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleDeltaSummary extends Command
{
    protected $signature = 'module:delta-summary {--against= : Path to snapshot JSON file} {--path= : Path to current catalog JSON file}';

    protected $description = 'Summarize version changes as upgrade/downgrade/unknown';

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

        $upgrades = 0;
        $downgrades = 0;
        $unknown = 0;

        foreach ($current as $slug => $version) {
            if (! isset($previous[$slug])) {
                continue;
            }

            if ($previous[$slug] === $version) {
                continue;
            }

            $cmp = $this->compareVersions($previous[$slug], $version);

            if ($cmp === 1) {
                $upgrades++;
            } elseif ($cmp === -1) {
                $downgrades++;
            } else {
                $unknown++;
            }
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Upgrades', $upgrades],
                ['Downgrades', $downgrades],
                ['Unknown', $unknown],
                ['Total changed', $upgrades + $downgrades + $unknown],
            ]
        );

        return self::SUCCESS;
    }

    private function compareVersions(string $old, string $new): int
    {
        $oldParts = explode('.', $old);
        $newParts = explode('.', $new);

        if (count($oldParts) < 2 || count($newParts) < 2) {
            return 0;
        }

        foreach ($oldParts as $p) {
            if (! ctype_digit($p)) {
                return 0;
            }
        }

        foreach ($newParts as $p) {
            if (! ctype_digit($p)) {
                return 0;
            }
        }

        $max = max(count($oldParts), count($newParts));

        for ($i = 0; $i < $max; $i++) {
            $o = isset($oldParts[$i]) ? (int) $oldParts[$i] : 0;
            $n = isset($newParts[$i]) ? (int) $newParts[$i] : 0;

            if ($n > $o) {
                return 1;
            }

            if ($n < $o) {
                return -1;
            }
        }

        return 0;
    }
}
