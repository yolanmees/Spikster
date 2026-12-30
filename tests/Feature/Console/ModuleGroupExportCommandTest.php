<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleGroupExportCommandTest extends TestCase
{
    public function test_exports_json_to_file(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
            ['slug' => 'pkg-b', 'category' => 'tools'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $out = tempnam(sys_get_temp_dir(), 'out');

        $this->assertSame(0, Artisan::call('module:group-export', [
            '--path' => $path,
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
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:group-export', [
            '--path' => $path,
            '--format' => 'csv',
        ]));
    }

    public function test_fails_on_unknown_group_field(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(1, Artisan::call('module:group-export', [
            '--path' => $path,
            '--group' => 'nonexistent',
        ]));
    }
}
