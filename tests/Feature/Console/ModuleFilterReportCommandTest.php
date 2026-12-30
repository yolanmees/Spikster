<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleFilterReportCommandTest extends TestCase
{
    public function test_reports_statistics(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
            ['slug' => 'pkg-b', 'category' => 'tools'],
            ['slug' => 'pkg-c', 'category' => 'cms'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:filter-report', ['--path' => $path, '--group' => 'category', '--value' => 'cms']));
    }

    public function test_reports_zero_matches(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:filter-report', ['--path' => $path, '--group' => 'category', '--value' => 'nonexistent']));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:filter-report', ['--path' => $path]));
    }
}
