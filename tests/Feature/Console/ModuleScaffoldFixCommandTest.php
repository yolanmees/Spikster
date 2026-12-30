<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldFixCommandTest extends TestCase
{
    public function test_dry_run_does_not_write(): void
    {
        $manifest = ['package_name' => 'my-module'];

        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode($manifest));

        $before = File::get($path);

        $this->assertSame(0, Artisan::call('module:scaffold-fix', [
            '--path' => $path,
            '--dry-run' => true,
        ]));

        $this->assertSame($before, File::get($path));
    }

    public function test_writes_missing_fields(): void
    {
        $manifest = ['package_name' => 'my-module'];

        $path = tempnam(sys_get_temp_dir(), 'man');
        File::put($path, json_encode($manifest));

        $this->assertSame(0, Artisan::call('module:scaffold-fix', ['--path' => $path]));

        $data = json_decode(File::get($path), true);
        $this->assertArrayHasKey('version', $data);
        $this->assertArrayHasKey('license_type', $data);
    }

    public function test_no_fixes_needed(): void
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

        $this->assertSame(0, Artisan::call('module:scaffold-fix', ['--path' => $path]));
    }

    public function test_fails_when_file_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-fix', ['--path' => $path]));
    }
}
