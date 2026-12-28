<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ScaffoldModuleManifest extends Command
{
    protected $signature = 'module:scaffold {name : Package name} {--path= : Output directory}';

    protected $description = 'Create a starter module manifest JSON file for the app store';

    public function handle(): int
    {
        $name = (string) $this->argument('name');
        $slug = Str::slug($name);

        if ($slug === '') {
            $this->error('Package name cannot be empty.');

            return self::FAILURE;
        }

        $directory = (string) ($this->option('path') ?: getcwd());
        $path = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$slug.'-manifest.json';

        if (file_exists($path)) {
            $this->error("Manifest already exists: {$path}");

            return self::FAILURE;
        }

        $manifest = [
            'package_name' => $slug,
            'display_name' => $name,
            'description' => '',
            'author' => '',
            'version' => '1.0.0',
            'category' => '',
            'license_type' => 'free',
            'repository_url' => null,
            'documentation_url' => null,
            'demo_url' => null,
            'compatibility' => [],
        ];

        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($json === false || file_put_contents($path, $json.PHP_EOL) === false) {
            $this->error("Could not write manifest: {$path}");

            return self::FAILURE;
        }

        $this->info("Created manifest: {$path}");

        return self::SUCCESS;
    }
}
