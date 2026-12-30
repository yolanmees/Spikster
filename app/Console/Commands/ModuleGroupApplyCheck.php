<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleGroupApplyCheck extends Command
{
    protected $signature = 'module:group-apply-check {--path= : Path to snapshot JSON file} {--export= : Path to grouped export file}';

    protected $description = 'Verify a snapshot against a grouped export';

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
                $indexed[$slug] = $entry;
            }
        }

        $applied = 0;
        $mismatch = 0;
        $missing = 0;
        $rows = [];

        foreach ($export as $row) {
            $slug = isset($row['slug']) ? (string) $row['slug'] : '';
            $group = isset($row['group']) ? (string) $row['group'] : '';

            if ($slug === '') {
                continue;
            }

            if (! isset($indexed[$slug])) {
                // added: check if present now? it's missing from snapshot => not applied
                $missing++;
                $rows[] = [$slug, 'missing'];

                continue;
            }

            $currentGroup = isset($indexed[$slug]['category']) ? (string) $indexed[$slug]['category'] : (isset($indexed[$slug]['group']) ? (string) $indexed[$slug]['group'] : '');

            if ($group === '' || $currentGroup === $group) {
                $applied++;
                $rows[] = [$slug, 'applied'];
            } else {
                $mismatch++;
                $rows[] = [$slug, 'mismatch (expected '.$group.', got '.$currentGroup.')'];
            }
        }

        $this->table(['Slug', 'Status'], $rows);
        $this->info('Applied: '.$applied.' | Mismatch: '.$mismatch.' | Missing: '.$missing);

        return self::SUCCESS;
    }
}
