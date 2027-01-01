<?php

namespace App\Console\Commands;

use App\Services\ModuleManifestValidator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ValidateModuleManifests extends Command
{
    protected $signature = 'module:validate-manifests {directory : Directory containing manifest JSON files} {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Validate all module manifests in a directory (read only)';

    public function handle(ModuleManifestValidator $validator): int
    {
        $directory = (string) $this->argument('directory');

        if (! File::isDirectory($directory)) {
            $this->error("Directory not found: {$directory}");

            return self::FAILURE;
        }

        $files = File::glob(rtrim($directory, '/').'/*.json');

        if (empty($files)) {
            $this->info('No manifest files found.');

            return self::SUCCESS;
        }

        $total = count($files);
        $validCount = 0;
        $invalidCount = 0;

        $rows = [];
        $report = [];

        foreach ($files as $file) {
            $contents = File::get($file);
            $manifest = json_decode((string) $contents, true);

            if (! is_array($manifest)) {
                $invalidCount++;
                $rows[] = [basename($file), 'invalid', 'Manifest must contain a JSON object.'];
                $report[] = ['file' => basename($file), 'status' => 'invalid', 'errors' => ['Manifest must contain a JSON object.']];

                continue;
            }

            $result = $validator->validate($manifest);

            if ($result['valid']) {
                $validCount++;
                $rows[] = [basename($file), 'valid', 'OK'];
                $report[] = ['file' => basename($file), 'status' => 'valid', 'errors' => []];
            } else {
                $invalidCount++;
                $rows[] = [basename($file), 'invalid', implode('; ', $result['errors'])];
                $report[] = ['file' => basename($file), 'status' => 'invalid', 'errors' => $result['errors']];
            }
        }

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = [
            'total' => $total,
            'valid' => $validCount,
            'invalid' => $invalidCount,
            'modules' => $report,
        ];

        if ($out !== '') {
            if (is_dir($out)) {
                $this->error('Output path is a directory.');

                return self::FAILURE;
            }

            file_put_contents($out, json_encode($payload, JSON_PRETTY_PRINT));

            $this->info("Report written to {$out}");

            return $invalidCount > 0 ? self::FAILURE : self::SUCCESS;
        }

        if ($format === 'json') {
            $this->line(json_encode($payload));

            return $invalidCount > 0 ? self::FAILURE : self::SUCCESS;
        }

        $this->table(['File', 'Status', 'Details'], $rows);
        $this->info("Total: {$total}, valid: {$validCount}, invalid: {$invalidCount}");

        return $invalidCount > 0 ? self::FAILURE : self::SUCCESS;
    }
}
