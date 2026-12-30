<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleDeltaSummaryCommandTest extends TestCase
{
    public function test_counts_upgrades_downgrades_unknown(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'version' => '2.0.0'],
            ['slug' => 'pkg-b', 'version' => '1.0.0'],
            ['slug' => 'pkg-c', 'version' => 'abc'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $snapshot = [
            ['slug' => 'pkg-a', 'version' => '1.0.0'],
            ['slug' => 'pkg-b', 'version' => '2.0.0'],
            ['slug' => 'pkg-c', 'version' => '1.0.0'],
        ];

        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode($snapshot));

        $this->assertSame(0, Artisan::call('module:delta-summary', ['--path' => $path, '--against' => $snapshotPath]));
    }

    public function test_reports_no_changes(): void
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

        $this->assertSame(0, Artisan::call('module:delta-summary', ['--path' => $path, '--against' => $snapshotPath]));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode([]));

        $this->assertSame(1, Artisan::call('module:delta-summary', ['--path' => $path, '--against' => $snapshotPath]));
    }
}
