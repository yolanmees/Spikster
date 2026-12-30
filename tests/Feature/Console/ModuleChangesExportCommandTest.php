<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleChangesExportCommandTest extends TestCase
{
    public function test_exports_json_to_file(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'version' => '1.0.0'],
            ['slug' => 'pkg-b', 'version' => '2.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $snapshot = [
            ['slug' => 'pkg-b', 'version' => '1.5.0'],
            ['slug' => 'pkg-c', 'version' => '3.0.0'],
        ];

        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode($snapshot));

        $out = tempnam(sys_get_temp_dir(), 'out');

        $this->assertSame(0, Artisan::call('module:changes-export', [
            '--path' => $path,
            '--against' => $snapshotPath,
            '--out' => $out,
            '--format' => 'json',
        ]));

        $this->assertFileExists($out);
        $data = json_decode(File::get($out), true);
        $this->assertIsArray($data);
    }

    public function test_exports_csv_to_stdout(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'version' => '1.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $snapshot = [
            ['slug' => 'pkg-a', 'version' => '1.0.0'],
        ];

        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode($snapshot));

        $this->assertSame(0, Artisan::call('module:changes-export', [
            '--path' => $path,
            '--against' => $snapshotPath,
            '--format' => 'csv',
        ]));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode([]));

        $this->assertSame(1, Artisan::call('module:changes-export', ['--path' => $path, '--against' => $snapshotPath]));
    }
}
