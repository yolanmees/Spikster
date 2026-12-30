<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleDeltaCheckCommandTest extends TestCase
{
    public function test_counts_ok_and_mismatch(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'version' => '2.0.0'],
            ['slug' => 'pkg-b', 'version' => '1.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $export = [
            ['slug' => 'pkg-a', 'old' => '1.0.0', 'new' => '2.0.0'],
            ['slug' => 'pkg-b', 'old' => '1.0.0', 'new' => '1.0.0'],
            ['slug' => 'pkg-z', 'old' => '1.0.0', 'new' => '2.0.0'],
        ];

        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode($export));

        $this->assertSame(0, Artisan::call('module:delta-check', ['--path' => $path, '--export' => $exportPath]));
    }

    public function test_verifies_csv_export(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'version' => '2.0.0'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $csv = "slug,old_version,new_version\npkg-a,1.0.0,2.0.0\n";
        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, $csv);

        $this->assertSame(0, Artisan::call('module:delta-check', ['--path' => $path, '--export' => $exportPath, '--format' => 'csv']));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode([]));

        $this->assertSame(1, Artisan::call('module:delta-check', ['--path' => $path, '--export' => $exportPath]));
    }
}
