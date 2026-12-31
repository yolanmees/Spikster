<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldSearchExportCommandTest extends TestCase
{
    public function test_exports_json_to_file(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/alpha-manifest.json', json_encode([
            'package_name' => 'alpha',
            'display_name' => 'Alpha Tool',
            'description' => 'First tool',
        ]));

        File::put($dir.'/beta-manifest.json', json_encode([
            'package_name' => 'beta',
            'display_name' => 'Beta Tool',
            'description' => 'Second tool',
        ]));

        $out = tempnam(sys_get_temp_dir(), 'out');

        $this->assertSame(0, Artisan::call('module:scaffold-search-export', [
            'term' => 'alpha',
            '--path' => $dir,
            '--out' => $out,
            '--format' => 'json',
        ]));

        $this->assertFileExists($out);
        $data = json_decode(File::get($out), true);
        $this->assertIsArray($data);
        $this->assertCount(1, $data);
        $this->assertSame('alpha', $data[0]['slug']);
    }

    public function test_exports_csv_to_stdout(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/alpha-manifest.json', json_encode([
            'package_name' => 'alpha',
            'display_name' => 'Alpha Tool',
            'description' => 'First tool',
        ]));

        $this->assertSame(0, Artisan::call('module:scaffold-search-export', [
            'term' => 'alpha',
            '--path' => $dir,
            '--format' => 'csv',
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-search-export', [
            'term' => 'alpha',
            '--path' => $path,
        ]));
    }
}
