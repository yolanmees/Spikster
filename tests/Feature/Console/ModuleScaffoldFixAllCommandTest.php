<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldFixAllCommandTest extends TestCase
{
    public function test_dry_run_does_not_write(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/broken-manifest.json', json_encode(['package_name' => 'broken']));

        $before = File::get($dir.'/broken-manifest.json');

        $this->assertSame(0, Artisan::call('module:scaffold-fix-all', [
            '--path' => $dir,
            '--dry-run' => true,
        ]));

        $this->assertSame($before, File::get($dir.'/broken-manifest.json'));
    }

    public function test_writes_missing_fields(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/broken-manifest.json', json_encode(['package_name' => 'broken']));

        $this->assertSame(0, Artisan::call('module:scaffold-fix-all', ['--path' => $dir]));

        $data = json_decode(File::get($dir.'/broken-manifest.json'), true);
        $this->assertArrayHasKey('version', $data);
        $this->assertArrayHasKey('license_type', $data);
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-fix-all', ['--path' => $path]));
    }
}
