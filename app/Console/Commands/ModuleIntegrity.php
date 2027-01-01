<?php

namespace App\Console\Commands;

use App\Models\Module;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleIntegrity extends Command
{
    protected $signature = 'module:integrity {--path= : Optional directory to hash} {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Print sha256 hashes for installed module files (read only)';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path !== '' && ! File::isDirectory($path)) {
            $this->error('Directory not found.');

            return self::FAILURE;
        }

        $modules = Module::query()
            ->where('is_installed', true)
            ->orderBy('name')
            ->get();

        if ($modules->isEmpty() && $path === '') {
            $this->info('No installed modules found.');

            return self::SUCCESS;
        }

        $targets = [];

        if ($path !== '') {
            $targets[] = ['name' => basename($path), 'path' => $path];
        } else {
            foreach ($modules as $module) {
                $candidate = base_path('Modules/'.str_replace(' ', '', (string) $module->name));
                if (File::isDirectory($candidate)) {
                    $targets[] = ['name' => $module->name, 'path' => $candidate];
                }
            }
        }

        if (empty($targets)) {
            $this->info('No module directories found.');

            return self::SUCCESS;
        }

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $report = [];

        foreach ($targets as $target) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($target['path'], \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            $files = [];

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->isReadable()) {
                    $files[] = [
                        'file' => str_replace($target['path'].'/', '', $file->getPathname()),
                        'sha256' => hash_file('sha256', $file->getPathname()),
                    ];
                }
            }

            $report[] = [
                'module' => $target['name'],
                'files' => $files,
            ];

            if ($format !== 'json' && $out === '') {
                $this->info('Module: '.$target['name']);
                $rows = array_map(fn (array $r): array => [$r['file'], $r['sha256']], $files);
                $this->table(['File', 'SHA256'], $rows);
            }
        }

        $payload = ['modules' => $report];

        if ($out !== '') {
            if (is_dir($out)) {
                $this->error('Output path is a directory.');

                return self::FAILURE;
            }

            file_put_contents($out, json_encode($payload, JSON_PRETTY_PRINT));

            $this->info("Report written to {$out}");

            return self::SUCCESS;
        }

        if ($format === 'json') {
            $this->line(json_encode($payload));

            return self::SUCCESS;
        }

        return self::SUCCESS;
    }
}
