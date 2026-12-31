<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldCountByExportCommandTest extends TestCase
{
    public function test_exports_json_to_file(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/a-manifest.json', json_encode([
            'package_name' => 'a',
            'category' => 'tools',
        ]));

        File::put($dir.'/b-manifest.json', json_encode([
            'package_name' => 'b',
            'category' => 'cms',
        ]));

        $out = tempnam(sys_get_temp_dir(), 'out');

        $this->assertSame(0, Artisan::call('module:scaffold-count-by-export', [
            '--path' => $dir,
            '--group' => 'category',
            '--out' => $out,
            '--format' => 'json',
        ]));

        $this->assertFileExists($out);
        $data = json_decode(File::get($out), true);
        $this->assertIsArray($data);
        $this->assertCount(2, $data);
    }

    public function test_exports_csv_to_stdout(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/a-manifest.json', json_encode([
            'package_name' => 'a',
            'category' => 'tools',
        ]));

        $this->assertSame(0, Artisan::call('module:scaffold-count-by-export', [
            '--path' => $dir,
            '--group' => 'category',
            '--format' => 'csv',
        ]));
    }

    public function test_fails_on_unknown_group(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        $this->assertSame(1, Artisan::call('module:scaffold-count-by-export', [
            '--path' => $dir,
            '--group' => 'nope',
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-count-by-export', ['--path' => $path]));
    }
}
