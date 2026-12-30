<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleApplyConflictExport extends Command
{
    protected $signature = 'module:apply-conflict-export {--path= : Path to snapshot JSON file} {--export= : Path to grouped export file} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export apply-conflicts results as JSON or CSV';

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

        $rows = [];

        foreach ($indexed as $slug => $entry) {
            if (! isset($exported[$slug])) {
                $rows[] = ['slug' => $slug, 'type' => 'only_snapshot', 'detail' => 'not in export'];
            } else {
                $diff = false;

                foreach (['category', 'group', 'version', 'checksum'] as $field) {
                    $a = isset($entry[$field]) ? (string) $entry[$field] : '';
                    $b = isset($exported[$slug][$field]) ? (string) $exported[$slug][$field] : (isset($exported[$slug]['group']) && $field === 'category' ? (string) $exported[$slug]['group'] : '');

                    if ($a !== '' && $b !== '' && $a !== $b) {
                        $diff = true;
                        break;
                    }
                }

                if ($diff) {
                    $rows[] = ['slug' => $slug, 'type' => 'conflict', 'detail' => 'field mismatch'];
                }
            }
        }

        foreach ($exported as $slug => $entry) {
            if (! isset($indexed[$slug])) {
                $rows[] = ['slug' => $slug, 'type' => 'only_export', 'detail' => 'not in snapshot'];
            }
        }

        usort($rows, fn ($a, $b) => strcmp($a['slug'], $b['slug']));

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['slug,type,detail'];

            foreach ($rows as $row) {
                $lines[] = $row['slug'].','.$row['type'].','.$row['detail'];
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
