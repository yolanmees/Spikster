<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ScaffoldModuleManifestCommandTest extends TestCase
{
    public function test_scaffolds_a_manifest_file(): void
    {
        $directory = sys_get_temp_dir().'/spikster-scaffold-'.uniqid();
        mkdir($directory);

        $this->assertSame(0, Artisan::call('module:scaffold', [
            'name' => 'Demo App',
            '--path' => $directory,
        ]));

        $path = $directory.'/demo-app-manifest.json';

        $this->assertFileExists($path);
        $manifest = json_decode((string) file_get_contents($path), true);
        $this->assertSame('demo-app', $manifest['package_name']);
        $this->assertSame('1.0.0', $manifest['version']);

        unlink($path);
        rmdir($directory);
    }

    public function test_does_not_overwrite_existing_manifest(): void
    {
        $directory = sys_get_temp_dir().'/spikster-scaffold-'.uniqid();
        mkdir($directory);
        $path = $directory.'/demo-app-manifest.json';
        file_put_contents($path, '{}');

        $this->assertSame(1, Artisan::call('module:scaffold', [
            'name' => 'Demo App',
            '--path' => $directory,
        ]));

        unlink($path);
        rmdir($directory);
    }
}
