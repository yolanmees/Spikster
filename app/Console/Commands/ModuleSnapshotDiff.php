<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSnapshotDiff extends Command
{
    protected $signature = 'module:snapshot-diff {--path= : Directory containing seal sidecars} {--against= : Path to snapshot JSON file}';

    protected $description = 'Diff current seals against a saved snapshot';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/seals');
        }

        if (! File::isDirectory($path)) {
            $this->error('Seal directory not found: '.$path);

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

        foreach (File::files($path) as $file) {
            if (! str_ends_with($file->getFilename(), '.seal.json')) {
                continue;
            }

            $seal = json_decode(File::get($file->getPathname()), true);

            $current[$file->getFilename()] = [
                'sha256' => is_array($seal) && isset($seal['sha256']) ? (string) $seal['sha256'] : '',
                'key_id' => is_array($seal) && isset($seal['key_id']) ? (string) $seal['key_id'] : '',
            ];
        }

        $previous = [];

        foreach ($snapshot as $entry) {
            if (isset($entry['file'])) {
                $previous[$entry['file']] = [
                    'sha256' => isset($entry['sha256']) ? (string) $entry['sha256'] : '',
                    'key_id' => isset($entry['key_id']) ? (string) $entry['key_id'] : '',
                ];
            }
        }

        $added = [];
        $removed = [];
        $changed = [];

        foreach ($current as $name => $info) {
            if (! isset($previous[$name])) {
                $added[] = $name.' ('.$info['sha256'].', '.$info['key_id'].')';
            } elseif ($previous[$name]['sha256'] !== $info['sha256']
                || $previous[$name]['key_id'] !== $info['key_id']) {
                $changed[] = $name.': '.$previous[$name]['sha256'].'/'.$previous[$name]['key_id']
                    .' -> '.$info['sha256'].'/'.$info['key_id'];
            }
        }

        foreach ($previous as $name => $info) {
            if (! isset($current[$name])) {
                $removed[] = $name.' ('.$info['sha256'].', '.$info['key_id'].')';
            }
        }

        $this->info('Added:');

        foreach ($added as $line) {
            $this->line('  + '.$line);
        }

        $this->info('Removed:');

        foreach ($removed as $line) {
            $this->line('  - '.$line);
        }

        $this->info('Changed:');

        foreach ($changed as $line) {
            $this->line('  ~ '.$line);
        }

        $this->info('Totals: added '.count($added).', removed '.count($removed).', changed '.count($changed));

        return self::SUCCESS;
    }
}
