<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSnapshotReport extends Command
{
    protected $signature = 'module:snapshot-report {--path= : Directory containing seal sidecars} {--snapshot= : Path to snapshot JSON file}';

    protected $description = 'Report current seals against a saved snapshot';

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

        $snapshotPath = (string) $this->option('snapshot');

        if ($snapshotPath === '' || ! File::exists($snapshotPath)) {
            $this->error('Snapshot file not found: '.$snapshotPath);

            return self::FAILURE;
        }

        $snapshot = json_decode(File::get($snapshotPath), true);

        if (! is_array($snapshot)) {
            $this->error('Invalid snapshot file.');

            return self::FAILURE;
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

        $valid = 0;
        $invalid = 0;
        $missing = 0;
        $extra = 0;
        $rows = [];

        foreach ($previous as $name => $info) {
            if (! isset($current[$name])) {
                $missing++;
                $rows[] = [$name, 'missing', '-', '-'];

                continue;
            }

            if ($current[$name]['sha256'] === $info['sha256']
                && $current[$name]['key_id'] === $info['key_id']) {
                $valid++;
                $rows[] = [$name, 'valid', $info['sha256'], $info['key_id']];
            } else {
                $invalid++;
                $rows[] = [$name, 'invalid', $info['sha256'].' -> '.$current[$name]['sha256'], $info['key_id'].' -> '.$current[$name]['key_id']];
            }
        }

        foreach ($current as $name => $info) {
            if (! isset($previous[$name])) {
                $extra++;
                $rows[] = [$name, 'extra', $info['sha256'], $info['key_id']];
            }
        }

        $this->table(['Seal', 'Status', 'SHA256', 'Key ID'], $rows);
        $this->info('Valid: '.$valid.' | Invalid: '.$invalid.' | Missing: '.$missing.' | Extra: '.$extra);

        return self::SUCCESS;
    }
}
