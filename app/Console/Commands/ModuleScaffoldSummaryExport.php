<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ModuleScaffoldSummaryExport extends Command
{
    protected $signature = 'module:scaffold-summary-export {--path= : Directory containing manifest files} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export scaffold summary totals as JSON or CSV';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/scaffolds');
        }

        if (! File::isDirectory($path)) {
            $this->error('Directory not found: '.$path);

            return self::FAILURE;
        }

        $files = File::files($path);

        $manifestFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '-manifest.json')) {
                $manifestFiles[] = $file->getPathname();
            }
        }

        $required = ['package_name', 'display_name', 'description', 'author', 'version', 'category', 'license_type'];

        $total = count($manifestFiles);
        $valid = 0;
        $invalid = 0;
        $missingCounts = [];

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            $isValid = true;

            if (! is_array($decoded)) {
                $isValid = false;
            } else {
                foreach ($required as $field) {
                    if (! isset($decoded[$field]) || (is_string($decoded[$field]) && trim($decoded[$field]) === '')) {
                        $isValid = false;
                        $missingCounts[$field] = ($missingCounts[$field] ?? 0) + 1;
                    }
                }

                $packageName = $decoded['package_name'] ?? null;

                if ($isValid && is_string($packageName)) {
                    $slug = $packageName;

                    if ($slug !== Str::slug($slug)) {
                        $isValid = false;
                    }
                }

                if ($isValid && isset($decoded['compatibility']) && ! is_array($decoded['compatibility'])) {
                    $isValid = false;
                }
            }

            if ($isValid) {
                $valid++;
            } else {
                $invalid++;
            }
        }

        arsort($missingCounts);

        $payload = [
            'manifests' => $total,
            'valid' => $valid,
            'invalid' => $invalid,
            'missing_fields' => $missingCounts,
        ];

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['metric,value'];
            $lines[] = 'manifests,'.$total;
            $lines[] = 'valid,'.$valid;
            $lines[] = 'invalid,'.$invalid;

            foreach ($missingCounts as $field => $count) {
                $lines[] = 'missing_'.$field.','.$count;
            }

            $output = implode("\n", $lines)."\n";
        } else {
            $output = json_encode($payload, JSON_PRETTY_PRINT);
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
