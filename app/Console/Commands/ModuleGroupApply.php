<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleGroupApply extends Command
{
    protected $signature = 'module:group-apply {--path= : Path to snapshot JSON file} {--export= : Path to grouped export file} {--write : Apply changes to snapshot}';

    protected $description = 'Apply a grouped export to a snapshot file';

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

        $indexed = [];

        foreach ($snapshot as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';

            if ($slug !== '') {
                $indexed[$slug] = $entry;
            }
        }

        $added = 0;
        $updated = 0;
        $rows = [];

        foreach ($export as $row) {
            $slug = isset($row['slug']) ? (string) $row['slug'] : '';
            $group = isset($row['group']) ? (string) $row['group'] : '';

            if ($slug === '') {
                continue;
            }

            if (! isset($indexed[$slug])) {
                $added++;

                if ($write) {
                    $indexed[$slug] = ['slug' => $slug, 'category' => $group];
                }

                $rows[] = [$slug, 'would add'];
            } else {
                $updated++;

                if ($write && $group !== '') {
                    $indexed[$slug]['category'] = $group;
                }

                $rows[] = [$slug, 'would update'];
            }
        }

        if (! $write) {
            $this->table(['Slug', 'Action'], $rows);
            $this->info('Would add: '.$added.' | update: '.$updated);
            $this->warn('Run with --write to apply to snapshot file.');

            return self::SUCCESS;
        }

        $newSnapshot = array_values($indexed);
        File::put($path, (string) json_encode($newSnapshot, JSON_PRETTY_PRINT));

        $this->info('Applied: added '.$added.', updated '.$updated);

        return self::SUCCESS;
    }
}
