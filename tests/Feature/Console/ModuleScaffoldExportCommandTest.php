<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldExportCommandTest extends TestCase
{
    public function test_exports_json_to_file(): void
    {
        $manifest = [
            'package_name' => 'my-module',
            'display_name' => 'My Module',
        ];

        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode($manifest));

        $out = tempnam(sys_get_temp_dir(), 'out');

        $this->assertSame(0, Artisan::call('module:scaffold-export', [
            '--path' => $path,
            '--out' => $out,
            '--format' => 'json',
        ]));

        $this->assertFileExists($out);
        $data = json_decode(File::get($out), true);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('fields', $data);
        $this->assertCount(11, $data['fields']);
    }

    public function test_exports_csv_to_stdout(): void
    {
        $manifest = [];
        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode($manifest));

        $this->assertSame(0, Artisan::call('module:scaffold-export', [
            '--path' => $path,
            '--format' => 'csv',
        ]));
    }

    public function test_fails_when_file_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-export', ['--path' => $path]));
    }
}
