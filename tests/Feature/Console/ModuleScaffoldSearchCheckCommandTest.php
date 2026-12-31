<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldSearchCheckCommandTest extends TestCase
{
    public function test_passes_with_hits(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/alpha-manifest.json', json_encode([
            'package_name' => 'alpha',
            'display_name' => 'Alpha Tool',
            'description' => 'First tool',
        ]));

        $this->assertSame(0, Artisan::call('module:scaffold-search-check', [
            'term' => 'alpha',
            '--path' => $dir,
        ]));
    }

    public function test_fails_with_no_hits(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/alpha-manifest.json', json_encode([
            'package_name' => 'alpha',
            'display_name' => 'Alpha Tool',
            'description' => 'First tool',
        ]));

        $this->assertSame(1, Artisan::call('module:scaffold-search-check', [
            'term' => 'zzznomatch',
            '--path' => $dir,
        ]));
    }

    public function test_fails_with_empty_term(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        $this->assertSame(1, Artisan::call('module:scaffold-search-check', [
            'term' => '',
            '--path' => $dir,
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-search-check', [
            'term' => 'alpha',
            '--path' => $path,
        ]));
    }
}
