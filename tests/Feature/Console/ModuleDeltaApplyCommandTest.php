<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleDeltaApplyCommandTest extends TestCase
{
    public function test_reports_without_write(): void
    {
        $snapshot = [
            ['slug' => 'pkg-a', 'version' => '1.0.0'],
            ['slug' => 'pkg-b', 'version' => '2.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'snap');
        File::put($path, json_encode($snapshot));

        $export = [
            ['slug' => 'pkg-c', 'change' => 'added', 'old' => '', 'new' => '3.0.0'],
            ['slug' => 'pkg-b', 'change' => 'removed', 'old' => '2.0.0', 'new' => ''],
            ['slug' => 'pkg-a', 'change' => 'changed', 'old' => '1.0.0', 'new' => '1.5.0'],
        ];

        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode($export));

        $this->assertSame(0, Artisan::call('module:delta-apply', ['--path' => $path, '--export' => $exportPath]));
    }

    public function test_applies_with_write(): void
    {
        $snapshot = [
            ['slug' => 'pkg-a', 'version' => '1.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'snap');
        File::put($path, json_encode($snapshot));

        $export = [
            ['slug' => 'pkg-a', 'change' => 'changed', 'old' => '1.0.0', 'new' => '1.5.0'],
        ];

        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode($export));

        $this->assertSame(0, Artisan::call('module:delta-apply', ['--path' => $path, '--export' => $exportPath, '--write' => true]));

        $data = json_decode(File::get($path), true);
        $this->assertSame('1.5.0', $data[0]['version']);
    }

    public function test_fails_when_snapshot_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode([]));

        $this->assertSame(1, Artisan::call('module:delta-apply', ['--path' => $path, '--export' => $exportPath]));
    }
}
