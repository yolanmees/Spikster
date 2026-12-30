<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldReportCommandTest extends TestCase
{
    public function test_reports_present_and_missing(): void
    {
        $manifest = [
            'package_name' => 'my-module',
            'display_name' => 'My Module',
            'description' => 'A test module',
            'author' => 'Tester',
            'version' => '1.0.0',
            'category' => 'tools',
            'license_type' => 'free',
        ];

        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode($manifest));

        $this->assertSame(0, Artisan::call('module:scaffold-report', ['--path' => $path]));
    }

    public function test_reports_all_missing_for_empty(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode([]));

        $this->assertSame(0, Artisan::call('module:scaffold-report', ['--path' => $path]));
    }

    public function test_fails_when_file_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-report', ['--path' => $path]));
    }
}
