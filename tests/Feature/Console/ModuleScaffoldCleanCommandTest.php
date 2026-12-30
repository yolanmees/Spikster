<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldCleanCommandTest extends TestCase
{
    public function test_removes_backup_files(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/my-module-manifest.json', json_encode(['package_name' => 'my-module']));
        File::put($dir.'/my-module-manifest.json.bak', 'backup');

        $this->assertSame(0, Artisan::call('module:scaffold-clean', ['--path' => $dir]));

        $this->assertFileDoesNotExist($dir.'/my-module-manifest.json.bak');
        $this->assertFileExists($dir.'/my-module-manifest.json');
    }

    public function test_dry_run_does_not_delete(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/my-module-manifest.json.bak', 'backup');

        $this->assertSame(0, Artisan::call('module:scaffold-clean', [
            '--path' => $dir,
            '--dry-run' => true,
        ]));

        $this->assertFileExists($dir.'/my-module-manifest.json.bak');
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-clean', ['--path' => $path]));
    }
}
