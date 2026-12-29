<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSealDiff extends Command
{
    protected $signature = 'module:seal-diff {--path= : First seal directory} {--against= : Second seal directory or seal export file}';

    protected $description = 'Diff two seal sets';

    public function handle(): int
    {
        $path = (string) $this->option('path');
        $against = (string) $this->option('against');

        if ($path === '' || ! File::isDirectory($path)) {
            $this->error('Seal directory not found: '.$path);

            return self::FAILURE;
        }

        $left = $this->loadSeals($path);

        $right = [];

        if ($against !== '' && File::isDirectory($against)) {
            $right = $this->loadSeals($against);
        } elseif ($against !== '' && File::exists($against)) {
            $decoded = json_decode(File::get($against), true);

            if (is_array($decoded)) {
                foreach ($decoded as $row) {
                    if (isset($row['seal_file'])) {
                        $right[$row['seal_file']] = [
                            'sha256' => isset($row['sha256_prefix']) ? (string) $row['sha256_prefix'] : '',
                            'key_id' => isset($row['key_id']) ? (string) $row['key_id'] : '',
                        ];
                    }
                }
            }
        } else {
            $this->error('Compare target not found: '.$against);

            return self::FAILURE;
        }

        $added = [];
        $removed = [];
        $changed = [];

        foreach ($right as $name => $info) {
            if (! isset($left[$name])) {
                $added[] = $name.' ('.$info['sha256'].', '.$info['key_id'].')';
            }
        }

        foreach ($left as $name => $info) {
            if (! isset($right[$name])) {
                $removed[] = $name.' ('.$info['sha256'].', '.$info['key_id'].')';
            } elseif ($left[$name]['sha256'] !== $right[$name]['sha256']
                || $left[$name]['key_id'] !== $right[$name]['key_id']) {
                $changed[] = $name.': '.$left[$name]['sha256'].'/'.$left[$name]['key_id']
                    .' -> '.$right[$name]['sha256'].'/'.$right[$name]['key_id'];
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
