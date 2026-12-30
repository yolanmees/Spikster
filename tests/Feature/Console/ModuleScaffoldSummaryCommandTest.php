<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldSummaryCommandTest extends TestCase
{
    public function test_summarizes_manifests(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        $valid = [
            'package_name' => 'my-module',
            'display_name' => 'My Module',
            'description' => 'A test module',
            'author' => 'Tester',
            'version' => '1.0.0',
            'category' => 'tools',
            'license_type' => 'free',
        ];

        File::put($dir.'/my-module-manifest.json', json_encode($valid));
        File::put($dir.'/broken-manifest.json', json_encode([]));

        $this->assertSame(0, Artisan::call('module:scaffold-summary', ['--path' => $dir]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-summary', ['--path' => $path]));
    }
}
