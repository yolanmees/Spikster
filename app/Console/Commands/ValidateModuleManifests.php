<?php

namespace App\Console\Commands;

use App\Services\ModuleManifestValidator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ValidateModuleManifests extends Command
{
    protected $signature = 'module:validate-manifests {directory : Directory containing manifest JSON files}';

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

        foreach ($files as $file) {
            $contents = File::get($file);
            $manifest = json_decode((string) $contents, true);

            if (! is_array($manifest)) {
                $invalidCount++;
                $rows[] = [basename($file), 'invalid', 'Manifest must contain a JSON object.'];

                continue;
            }

            $result = $validator->validate($manifest);

            if ($result['valid']) {
                $validCount++;
                $rows[] = [basename($file), 'valid', 'OK'];
            } else {
                $invalidCount++;
                $rows[] = [basename($file), 'invalid', implode('; ', $result['errors'])];
            }
        }

        $this->table(['File', 'Status', 'Details'], $rows);
        $this->info("Total: {$total}, valid: {$validCount}, invalid: {$invalidCount}");

        return $invalidCount > 0 ? self::FAILURE : self::SUCCESS;
    }
}
