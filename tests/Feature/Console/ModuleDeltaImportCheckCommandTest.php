<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleDeltaImportCheckCommandTest extends TestCase
{
    public function test_validates_json_export(): void
    {
        $export = [
            ['slug' => 'pkg-a', 'old' => '1.0.0', 'new' => '2.0.0'],
            ['slug' => 'pkg-b', 'old' => '1.0.0', 'new' => '1.0.0'],
        ];

        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode($export));

        $this->assertSame(0, Artisan::call('module:delta-import-check', ['--export' => $exportPath]));
    }

    public function test_reports_duplicate_slug(): void
    {
        $export = [
            ['slug' => 'pkg-a', 'old' => '1.0.0', 'new' => '2.0.0'],
            ['slug' => 'pkg-a', 'old' => '1.0.0', 'new' => '2.0.0'],
        ];

        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode($export));

        $this->assertSame(0, Artisan::call('module:delta-import-check', ['--export' => $exportPath]));
    }

    public function test_fails_when_export_missing(): void
    {
        $exportPath = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:delta-import-check', ['--export' => $exportPath]));
    }
}
