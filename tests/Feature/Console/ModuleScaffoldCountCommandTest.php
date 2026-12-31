<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldCountCommandTest extends TestCase
{
    public function test_counts_total(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/valid-manifest.json', json_encode([
            'package_name' => 'valid',
            'display_name' => 'Valid',
            'description' => 'Valid desc',
            'author' => 'Tester',
            'version' => '1.0.0',
            'category' => 'tools',
            'license_type' => 'free',
        ]));

        File::put($dir.'/broken-manifest.json', json_encode([]));

        $this->assertSame(0, Artisan::call('module:scaffold-count', ['--path' => $dir]));
    }

    public function test_counts_valid_only(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/valid-manifest.json', json_encode([
            'package_name' => 'valid',
            'display_name' => 'Valid',
            'description' => 'Valid desc',
            'author' => 'Tester',
            'version' => '1.0.0',
            'category' => 'tools',
            'license_type' => 'free',
        ]));

        File::put($dir.'/broken-manifest.json', json_encode([]));

        $this->assertSame(0, Artisan::call('module:scaffold-count', [
            '--path' => $dir,
            '--valid' => true,
        ]));
    }

    public function test_counts_invalid_only(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/valid-manifest.json', json_encode([
            'package_name' => 'valid',
            'display_name' => 'Valid',
            'description' => 'Valid desc',
            'author' => 'Tester',
            'version' => '1.0.0',
            'category' => 'tools',
            'license_type' => 'free',
        ]));

        File::put($dir.'/broken-manifest.json', json_encode([]));

        $this->assertSame(0, Artisan::call('module:scaffold-count', [
            '--path' => $dir,
            '--invalid' => true,
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-count', ['--path' => $path]));
    }
}
