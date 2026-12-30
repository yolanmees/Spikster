<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleApplyExportBy extends Command
{
    protected $signature = 'module:apply-export-by {--path= : Path to snapshot JSON file} {--export= : Path to grouped export file} {--group=category : Group field} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export apply-report-by results per group as JSON or CSV';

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

        foreach ($export as $row) {
            $slug = isset($row['slug']) ? (string) $row['slug'] : '';
            $group = isset($row['group']) ? (string) $row['group'] : '(none)';

            if ($slug === '') {
                continue;
            }

            if (! isset($groups[$group])) {
                $groups[$group] = ['correct' => 0, 'mismatch' => 0];
            }

            if (! isset($indexed[$slug])) {
                $groups[$group]['mismatch']++;

                continue;
            }

            $currentGroup = isset($indexed[$slug][$groupField]) ? (string) $indexed[$slug][$groupField] : '';

            if ($group === '' || $currentGroup === $group) {
                $groups[$group]['correct']++;
            } else {
                $groups[$group]['mismatch']++;
            }
        }

        $rows = [];

        foreach ($groups as $group => $counts) {
            $rows[] = ['group' => $group, 'correct' => $counts['correct'], 'mismatch' => $counts['mismatch']];
        }

        usort($rows, fn ($a, $b) => strcmp($a['group'], $b['group']));

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['group,correct,mismatch'];

            foreach ($rows as $row) {
                $lines[] = $row['group'].','.$row['correct'].','.$row['mismatch'];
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
