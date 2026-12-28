<?php

namespace App\Console\Commands;

use App\Services\ModuleManifestValidator;
use Illuminate\Console\Command;

class ValidateModuleManifest extends Command
{
    protected $signature = 'module:validate-manifest {file : Path to a module manifest JSON file}';

    protected $description = 'Validate a module manifest JSON file for the app store';

    public function handle(ModuleManifestValidator $validator): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Manifest file not found or not readable: {$path}");

            return self::FAILURE;
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            $this->error("Could not read manifest file: {$path}");

            return self::FAILURE;
        }

        $manifest = json_decode($contents, true);

        if (! is_array($manifest)) {
            $this->error('Manifest must contain a JSON object.');

            return self::FAILURE;
        }

        $result = $validator->validate($manifest);

        if ($result['valid']) {
            $this->info('Manifest is valid.');

            return self::SUCCESS;
        }

        $this->error('Manifest is invalid:');

        foreach ($result['errors'] as $error) {
            $this->line(' - '.$error);
        }

        return self::FAILURE;
    }
}
