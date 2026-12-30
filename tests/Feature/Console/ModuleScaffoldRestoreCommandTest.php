<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldRestoreCommandTest extends TestCase
{
    public function test_restores_from_backup(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/my-module-manifest.json', json_encode(['package_name' => 'changed']));
        File::put($dir.'/my-module-manifest.json.bak', json_encode(['package_name' => 'original']));

        $this->assertSame(0, Artisan::call('module:scaffold-restore', ['--path' => $dir]));

        $data = json_decode(File::get($dir.'/my-module-manifest.json'), true);
        $this->assertSame('original', $data['package_name']);
    }

    public function test_dry_run_does_not_write(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/my-module-manifest.json', json_encode(['package_name' => 'changed']));
        File::put($dir.'/my-module-manifest.json.bak', json_encode(['package_name' => 'original']));

        $this->assertSame(0, Artisan::call('module:scaffold-restore', [
            '--path' => $dir,
            '--dry-run' => true,
        ]));

        $data = json_decode(File::get($dir.'/my-module-manifest.json'), true);
        $this->assertSame('changed', $data['package_name']);
    }

    public function test_skips_without_backup(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/my-module-manifest.json', json_encode(['package_name' => 'my-module']));

        $this->assertSame(0, Artisan::call('module:scaffold-restore', ['--path' => $dir]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-restore', ['--path' => $path]));
    }
}
