<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldCheckCommandTest extends TestCase
{
    public function test_passes_for_valid_manifest(): void
    {
        $manifest = [
            'package_name' => 'my-module',
            'display_name' => 'My Module',
            'description' => 'A test module',
            'author' => 'Tester',
            'version' => '1.0.0',
            'category' => 'tools',
            'license_type' => 'free',
            'repository_url' => null,
            'documentation_url' => null,
            'demo_url' => null,
            'compatibility' => [],
        ];

        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode($manifest));

        $this->assertSame(0, Artisan::call('module:scaffold-check', ['--path' => $path]));
    }

    public function test_fails_for_missing_required_fields(): void
    {
        $manifest = [
            'package_name' => 'my-module',
        ];

        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode($manifest));

        $this->assertSame(1, Artisan::call('module:scaffold-check', ['--path' => $path]));
    }

    public function test_fails_for_invalid_slug(): void
    {
        $manifest = [
            'package_name' => 'My Module!',
            'display_name' => 'My Module',
            'description' => 'A test module',
            'author' => 'Tester',
            'version' => '1.0.0',
            'category' => 'tools',
            'license_type' => 'free',
        ];

        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode($manifest));

        $this->assertSame(1, Artisan::call('module:scaffold-check', ['--path' => $path]));
    }

    public function test_fails_when_file_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-check', ['--path' => $path]));
    }
}
