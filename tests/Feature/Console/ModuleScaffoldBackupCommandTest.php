<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldBackupCommandTest extends TestCase
{
    public function test_creates_backups(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/my-module-manifest.json', json_encode(['package_name' => 'my-module']));

        $this->assertSame(0, Artisan::call('module:scaffold-backup', ['--path' => $dir]));

        $this->assertFileExists($dir.'/my-module-manifest.json.bak');
    }

    public function test_skips_existing_without_force(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/my-module-manifest.json', json_encode(['package_name' => 'my-module']));
        File::put($dir.'/my-module-manifest.json.bak', 'old');

        $this->assertSame(0, Artisan::call('module:scaffold-backup', ['--path' => $dir]));

        $this->assertSame('old', File::get($dir.'/my-module-manifest.json.bak'));
    }

    public function test_force_overwrites(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/my-module-manifest.json', json_encode(['package_name' => 'my-module']));
        File::put($dir.'/my-module-manifest.json.bak', 'old');

        $this->assertSame(0, Artisan::call('module:scaffold-backup', [
            '--path' => $dir,
            '--force' => true,
        ]));

        $this->assertNotSame('old', File::get($dir.'/my-module-manifest.json.bak'));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-backup', ['--path' => $path]));
    }
}
