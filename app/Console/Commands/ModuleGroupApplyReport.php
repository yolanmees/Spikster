<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleGroupApplyReport extends Command
{
    protected $signature = 'module:group-apply-report {--path= : Path to snapshot JSON file} {--export= : Path to grouped export file}';

    protected $description = 'Report group-apply results against a snapshot';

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

        $groups = [];

        foreach ($export as $row) {
            $slug = isset($row['slug']) ? (string) $row['slug'] : '';
            $group = isset($row['group']) ? (string) $row['group'] : '(none)';

            if ($slug === '') {
                continue;
            }

            if (! isset($groups[$group])) {
                $groups[$group] = ['applied' => 0, 'mismatch' => 0];
            }

            if (! isset($indexed[$slug])) {
                $groups[$group]['mismatch']++;

                continue;
            }

            $currentGroup = isset($indexed[$slug]['category']) ? (string) $indexed[$slug]['category'] : (isset($indexed[$slug]['group']) ? (string) $indexed[$slug]['group'] : '');

            if ($group === '' || $currentGroup === $group) {
                $groups[$group]['applied']++;
            } else {
                $groups[$group]['mismatch']++;
            }
        }

        $rows = [];

        foreach ($groups as $name => $counts) {
            $rows[] = [$name, $counts['applied'], $counts['mismatch']];
        }

        $this->table(['Group', 'Applied', 'Mismatch'], $rows);

        return self::SUCCESS;
    }
}
