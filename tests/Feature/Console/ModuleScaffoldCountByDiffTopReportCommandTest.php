<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldCountByDiffTopReportCommandTest extends TestCase
{
    public function test_reports_summary(): void
    {
        $base = sys_get_temp_dir().'/scaffolds-base-'.uniqid();
        $against = sys_get_temp_dir().'/scaffolds-against-'.uniqid();
        File::makeDirectory($base);
        File::makeDirectory($against);

        File::put($base.'/a-manifest.json', json_encode([
            'package_name' => 'a',
            'category' => 'tools',
        ]));

        File::put($base.'/b-manifest.json', json_encode([
            'package_name' => 'b',
            'category' => 'cms',
        ]));

        File::put($against.'/a-manifest.json', json_encode([
            'package_name' => 'a',
            'category' => 'tools',
        ]));

        File::put($against.'/c-manifest.json', json_encode([
            'package_name' => 'c',
            'category' => 'tools',
        ]));

        $this->assertSame(0, Artisan::call('module:scaffold-count-by-diff-top-report', [
            '--path' => $base,
            '--against' => $against,
            '--group' => 'category',
            '--limit' => 10,
        ]));
    }

    public function test_fails_on_unknown_group(): void
    {
        $base = sys_get_temp_dir().'/scaffolds-base-'.uniqid();
        $against = sys_get_temp_dir().'/scaffolds-against-'.uniqid();
        File::makeDirectory($base);
        File::makeDirectory($against);

        $this->assertSame(1, Artisan::call('module:scaffold-count-by-diff-top-report', [
            '--path' => $base,
            '--against' => $against,
            '--group' => 'nope',
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $against = '/tmp/does-not-exist-2-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-count-by-diff-top-report', [
            '--path' => $path,
            '--against' => $against,
        ]));
    }
}
