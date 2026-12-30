<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleDeltaApplyCheckCommandTest extends TestCase
{
    public function test_verifies_applied_delta(): void
    {
        $snapshot = [
            ['slug' => 'pkg-a', 'version' => '1.5.0'],
            ['slug' => 'pkg-c', 'version' => '3.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'snap');
        File::put($path, json_encode($snapshot));

        $export = [
            ['slug' => 'pkg-a', 'change' => 'changed', 'old' => '1.0.0', 'new' => '1.5.0'],
            ['slug' => 'pkg-b', 'change' => 'removed', 'old' => '2.0.0', 'new' => ''],
            ['slug' => 'pkg-c', 'change' => 'added', 'old' => '', 'new' => '3.0.0'],
        ];

        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode($export));

        $this->assertSame(0, Artisan::call('module:delta-apply-check', ['--path' => $path, '--export' => $exportPath]));
    }

    public function test_reports_mismatch(): void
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

        $this->assertSame(0, Artisan::call('module:delta-apply-check', ['--path' => $path, '--export' => $exportPath]));
    }

    public function test_fails_when_snapshot_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode([]));

        $this->assertSame(1, Artisan::call('module:delta-apply-check', ['--path' => $path, '--export' => $exportPath]));
    }
}
