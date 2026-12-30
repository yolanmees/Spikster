<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleConflictsByExport extends Command
{
    protected $signature = 'module:conflicts-by-export {--path= : Path to snapshot JSON file} {--export= : Path to grouped export file} {--group=category : Group field} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export conflicts-by results per group as JSON or CSV';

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

        $groupField = (string) $this->option('group');

        if ($groupField === '') {
            $groupField = 'category';
        }

        $indexed = [];

        foreach ($snapshot as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';

            if ($slug !== '') {
                $indexed[$slug] = $entry;
            }
        }

        $groups = [];

        foreach ($exported = $export as $row) {
            $slug = isset($row['slug']) ? (string) $row['slug'] : '';
            $group = isset($row['group']) ? (string) $row['group'] : (isset($row[$groupField]) ? (string) $row[$groupField] : '(none)');

            if ($slug === '') {
                continue;
            }

            if (! isset($groups[$group])) {
                $groups[$group] = ['conflicts' => 0, 'detail' => ''];
            }

            $detail = '';

            if (! isset($indexed[$slug])) {
                $detail = 'only in export';
            } else {
                $entry = $indexed[$slug];
                $diff = false;

                foreach (['category', 'group', 'version', 'checksum'] as $field) {
                    $a = isset($entry[$field]) ? (string) $entry[$field] : '';
                    $b = isset($row[$field]) ? (string) $row[$field] : (isset($row['group']) && $field === 'category' ? (string) $row['group'] : '');

                    if ($a !== '' && $b !== '' && $a !== $b) {
                        $diff = true;
                        break;
                    }
                }

                if ($diff) {
                    $detail = 'conflict';
                } else {
                    $detail = 'match';
                }
            }

            if (! isset($indexed[$slug])) {
                $groups[$group]['conflicts']++;
            } elseif ($detail === 'conflict') {
                $groups[$group]['conflicts']++;
            }
        }

        // only_snapshot
        foreach ($indexed as $slug => $entry) {
            if (isset($exported[$slug])) {
                continue;
            }

            $group = isset($entry[$groupField]) ? (string) $entry[$groupField] : (isset($entry['group']) ? (string) $entry['group'] : '(none)');

            if (! isset($groups[$group])) {
                $groups[$group] = ['conflicts' => 0, 'detail' => ''];
            }
        }

        $rows = [];

        foreach ($groups as $group => $counts) {
            $rows[] = ['group' => $group, 'conflicts' => $counts['conflicts'], 'detail' => $counts['detail']];
        }

        usort($rows, fn ($a, $b) => strcmp($a['group'], $b['group']));

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['group,conflicts,detail'];

            foreach ($rows as $row) {
                $lines[] = $row['group'].','.$row['conflicts'].','.$row['detail'];
            }

            $output = implode("\n", $lines)."\n";
        } else {
            $output = json_encode($rows, JSON_PRETTY_PRINT);
        }

        $outPath = (string) $this->option('out');

        if ($outPath !== '') {
            File::put($outPath, (string) $output);

            $this->info('Export written to '.$outPath);
        } else {
            $this->line((string) $output);
        }

        return self::SUCCESS;
    }
}
