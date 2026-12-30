<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldDiffCommandTest extends TestCase
{
    public function test_reports_missing_and_extra(): void
    {
        $manifest = [
            'package_name' => 'my-module',
            'extra_field' => 'x',
        ];

        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode($manifest));

        $this->assertSame(0, Artisan::call('module:scaffold-diff', ['--path' => $path]));
    }

    public function test_reports_no_diff_for_full_manifest(): void
    {
        $manifest = [
            'package_name' => 'my-module',
            'display_name' => 'My Module',
            'description' => 'A test module',
            'author' => 'Tester',
            'version' => '1.0.0',
            'category' => 'tools',
            'license_type' => 'free',
            'repository_url' => 'https://example.com',
            'documentation_url' => 'https://example.com/docs',
            'demo_url' => 'https://example.com/demo',
            'compatibility' => [],
        ];

        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode($manifest));

        $this->assertSame(0, Artisan::call('module:scaffold-diff', ['--path' => $path]));
    }

    public function test_fails_when_file_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-diff', ['--path' => $path]));
    }
}
