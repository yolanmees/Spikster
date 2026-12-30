<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleChangesReportCommandTest extends TestCase
{
    public function test_reports_changes_per_group(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms', 'version' => '1.0.0'],
            ['slug' => 'pkg-b', 'category' => 'cms', 'version' => '2.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $snapshot = [
            ['slug' => 'pkg-b', 'category' => 'cms', 'version' => '1.5.0'],
            ['slug' => 'pkg-c', 'category' => 'tools', 'version' => '3.0.0'],
        ];

        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode($snapshot));

        $this->assertSame(0, Artisan::call('module:changes-report', ['--path' => $path, '--against' => $snapshotPath]));
    }

    public function test_reports_no_changes(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms', 'version' => '1.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $snapshot = [
            ['slug' => 'pkg-a', 'category' => 'cms', 'version' => '1.0.0'],
        ];

        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode($snapshot));

        $this->assertSame(0, Artisan::call('module:changes-report', ['--path' => $path, '--against' => $snapshotPath]));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode([]));

        $this->assertSame(1, Artisan::call('module:changes-report', ['--path' => $path, '--against' => $snapshotPath]));
    }
}
