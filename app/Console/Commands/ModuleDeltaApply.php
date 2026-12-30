<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleDeltaApply extends Command
{
    protected $signature = 'module:delta-apply {--path= : Path to snapshot JSON file} {--export= : Path to exported delta file} {--write : Apply changes to snapshot}';

    protected $description = 'Apply a delta export to a snapshot file';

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

        $write = (bool) $this->option('write');

        // index snapshot by slug
        $indexed = [];

        foreach ($snapshot as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';

            if ($slug !== '') {
                $indexed[$slug] = $entry;
            }
        }

        $added = 0;
        $removed = 0;
        $changed = 0;
        $rows = [];

        foreach ($export as $row) {
            $slug = isset($row['slug']) ? (string) $row['slug'] : '';
            $change = isset($row['change']) ? (string) $row['change'] : '';
            $old = isset($row['old']) ? (string) $row['old'] : '';
            $new = isset($row['new']) ? (string) $row['new'] : '';

            if ($slug === '') {
                continue;
            }

            if ($change === 'added') {
                $added++;

                if ($write) {
                    $indexed[$slug] = ['slug' => $slug, 'version' => $new];
                }

                $rows[] = [$slug, 'would add'];
            } elseif ($change === 'removed') {
                $removed++;

                if ($write) {
                    unset($indexed[$slug]);
                }

                $rows[] = [$slug, 'would remove'];
            } elseif ($change === 'changed') {
                $changed++;

                if ($write && isset($indexed[$slug])) {
                    $indexed[$slug]['version'] = $new;
                }

                $rows[] = [$slug, 'would change'];
            }
        }

        if (! $write) {
            $this->table(['Slug', 'Action'], $rows);
            $this->info('Would add: '.$added.' | remove: '.$removed.' | change: '.$changed);
            $this->warn('Run with --write to apply to snapshot file.');

            return self::SUCCESS;
        }

        // rewrite snapshot
        $newSnapshot = array_values($indexed);
        File::put($path, (string) json_encode($newSnapshot, JSON_PRETTY_PRINT));

        $this->info('Applied: added '.$added.', removed '.$removed.', changed '.$changed);

        return self::SUCCESS;
    }
}
