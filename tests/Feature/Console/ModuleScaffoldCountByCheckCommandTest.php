<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldCountByCheckCommandTest extends TestCase
{
    public function test_passes_with_groups(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/a-manifest.json', json_encode([
            'package_name' => 'a',
            'category' => 'tools',
        ]));

        $this->assertSame(0, Artisan::call('module:scaffold-count-by-check', [
            '--path' => $dir,
            '--group' => 'category',
        ]));
    }

    public function test_fails_on_unknown_group(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        $this->assertSame(1, Artisan::call('module:scaffold-count-by-check', [
            '--path' => $dir,
            '--group' => 'nope',
        ]));
    }

    public function test_fails_when_empty(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        $this->assertSame(1, Artisan::call('module:scaffold-count-by-check', [
            '--path' => $dir,
            '--group' => 'category',
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-count-by-check', ['--path' => $path]));
    }
}
