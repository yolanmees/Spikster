<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldSummaryExportCommandTest extends TestCase
{
    public function test_exports_json_to_file(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        $valid = [
            'package_name' => 'my-module',
            'display_name' => 'My Module',
            'description' => 'A test module',
            'author' => 'Tester',
            'version' => '1.0.0',
            'category' => 'tools',
            'license_type' => 'free',
        ];

        File::put($dir.'/my-module-manifest.json', json_encode($valid));
        File::put($dir.'/broken-manifest.json', json_encode([]));

        $out = tempnam(sys_get_temp_dir(), 'out');

        $this->assertSame(0, Artisan::call('module:scaffold-summary-export', [
            '--path' => $dir,
            '--out' => $out,
            '--format' => 'json',
        ]));

        $this->assertFileExists($out);
        $data = json_decode(File::get($out), true);
        $this->assertIsArray($data);
        $this->assertSame(2, $data['manifests']);
        $this->assertSame(1, $data['valid']);
        $this->assertSame(1, $data['invalid']);
    }

    public function test_exports_csv_to_stdout(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/broken-manifest.json', json_encode([]));

        $this->assertSame(0, Artisan::call('module:scaffold-summary-export', [
            '--path' => $dir,
            '--format' => 'csv',
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-summary-export', ['--path' => $path]));
    }
}
