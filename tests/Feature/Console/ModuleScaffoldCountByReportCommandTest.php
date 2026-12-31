<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldCountByReportCommandTest extends TestCase
{
    public function test_reports_summary(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/a-manifest.json', json_encode([
            'package_name' => 'a',
            'category' => 'tools',
        ]));

        File::put($dir.'/b-manifest.json', json_encode([
            'package_name' => 'b',
            'category' => 'cms',
        ]));

        File::put($dir.'/c-manifest.json', json_encode([
            'package_name' => 'c',
            'category' => 'tools',
        ]));

        $this->assertSame(0, Artisan::call('module:scaffold-count-by-report', [
            '--path' => $dir,
            '--group' => 'category',
        ]));
    }

    public function test_fails_on_unknown_group(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        $this->assertSame(1, Artisan::call('module:scaffold-count-by-report', [
            '--path' => $dir,
            '--group' => 'nope',
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-count-by-report', ['--path' => $path]));
    }
}
