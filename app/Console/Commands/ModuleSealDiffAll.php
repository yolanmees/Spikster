<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSealDiffAll extends Command
{
    protected $signature = 'module:seal-diff-all {--path= : First seal directory} {--against= : Second seal directory}';

    protected $description = 'Diff two seal directories';

    public function handle(): int
    {
        $path = (string) $this->option('path');
        $against = (string) $this->option('against');

        if ($path === '' || ! File::isDirectory($path)) {
            $this->error('Seal directory not found: '.$path);

            return self::FAILURE;
        }

        if ($against === '' || ! File::isDirectory($against)) {
            $this->error('Compare directory not found: '.$against);

            return self::FAILURE;
        }

        $left = $this->loadSeals($path);
        $right = $this->loadSeals($against);

        $added = 0;
        $removed = 0;
        $changed = 0;
        $rows = [];

        foreach ($right as $name => $info) {
            if (! isset($left[$name])) {
                $added++;
                $rows[] = [$name, 'added', $info['sha256'], $info['key_id']];
            }
        }

        foreach ($left as $name => $info) {
            if (! isset($right[$name])) {
                $removed++;
                $rows[] = [$name, 'removed', $info['sha256'], $info['key_id']];
            } elseif ($left[$name]['sha256'] !== $right[$name]['sha256']
                || $left[$name]['key_id'] !== $right[$name]['key_id']) {
                $changed++;
                $rows[] = [$name, 'changed', $left[$name]['sha256'].' -> '.$right[$name]['sha256'], $left[$name]['key_id'].' -> '.$right[$name]['key_id']];
            }
        }

        $this->table(['Seal', 'Status', 'SHA256', 'Key ID'], $rows);
        $this->info('Added: '.$added.' | Removed: '.$removed.' | Changed: '.$changed);

        return self::SUCCESS;
    }

    /** @return array<string, array{sha256: string, key_id: string}> */
    private function loadSeals(string $dir): array
    {
        $result = [];
        $files = File::files($dir);

        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.seal.json')) {
                continue;
            }

            $seal = json_decode(File::get($file->getPathname()), true);

            $sha = '';

            if (is_array($seal) && isset($seal['sha256'])) {
                $sha = (string) $seal['sha256'];
            }

            $keyId = '';

            if (is_array($seal) && isset($seal['key_id'])) {
                $keyId = (string) $seal['key_id'];
            }

            $result[$file->getFilename()] = ['sha256' => $sha, 'key_id' => $keyId];
        }

        return $result;
    }
}
