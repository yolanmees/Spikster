<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleApplyConflicts extends Command
{
    protected $signature = 'module:apply-conflicts {--path= : Path to snapshot JSON file} {--export= : Path to grouped/apply export file}';

    protected $description = 'Report conflicts between a snapshot and an export';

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

        $exported = [];

        foreach ($export as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';

            if ($slug !== '') {
                $exported[$slug] = $entry;
            }
        }

        $conflicts = [];
        $onlySnapshot = [];
        $onlyExport = [];

        foreach ($indexed as $slug => $entry) {
            if (! isset($exported[$slug])) {
                $onlySnapshot[] = $slug;

                continue;
            }

            $exportEntry = $exported[$slug];

            // compare relevant fields
            $diff = false;

            foreach (['category', 'group', 'version', 'checksum'] as $field) {
                $a = isset($entry[$field]) ? (string) $entry[$field] : '';
                $b = isset($exportEntry[$field]) ? (string) $exportEntry[$field] : (isset($exportEntry['group']) && $field === 'category' ? (string) $exportEntry['group'] : '');

                if ($a !== '' && $b !== '' && $a !== $b) {
                    $diff = true;
                    break;
                }
            }

            if ($diff) {
                $conflicts[] = $slug;
            }
        }

        foreach ($exported as $slug => $entry) {
            if (! isset($indexed[$slug])) {
                $onlyExport[] = $slug;
            }
        }

        $rows = [];

        foreach ($conflicts as $slug) {
            $rows[] = [$slug, 'conflict'];
        }

        foreach ($onlySnapshot as $slug) {
            $rows[] = [$slug, 'only in snapshot'];
        }

        foreach ($onlyExport as $slug) {
            $rows[] = [$slug, 'only in export'];
        }

        $this->table(['Slug', 'Status'], $rows);
        $this->info('Conflicts: '.count($conflicts).' | Only snapshot: '.count($onlySnapshot).' | Only export: '.count($onlyExport));

        return self::SUCCESS;
    }
}
