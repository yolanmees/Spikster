<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleConflictsByCommandTest extends TestCase
{
    public function test_reports_conflicts_per_group(): void
    {
        $snapshot = [
            ['slug' => 'pkg-a', 'category' => 'cms', 'version' => '1.0.0'],
            ['slug' => 'pkg-b', 'category' => 'cms', 'version' => '2.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'snap');
        File::put($path, json_encode($snapshot));

        $export = [
            ['slug' => 'pkg-a', 'group' => 'tools', 'version' => '1.0.0'],
            ['slug' => 'pkg-c', 'group' => 'cms', 'version' => '3.0.0'],
        ];

        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode($export));

        $this->assertSame(0, Artisan::call('module:conflicts-by', ['--path' => $path, '--export' => $exportPath, '--group' => 'category']));
    }

    public function test_reports_no_conflicts(): void
    {
        $snapshot = [
            ['slug' => 'pkg-a', 'category' => 'cms', 'version' => '1.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'snap');
        File::put($path, json_encode($snapshot));

        $export = [
            ['slug' => 'pkg-a', 'group' => 'cms', 'version' => '1.0.0'],
        ];

        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode($export));

        $this->assertSame(0, Artisan::call('module:conflicts-by', ['--path' => $path, '--export' => $exportPath, '--group' => 'category']));
    }

    public function test_fails_when_snapshot_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode([]));

        $this->assertSame(1, Artisan::call('module:conflicts-by', ['--path' => $path, '--export' => $exportPath]));
    }
}
