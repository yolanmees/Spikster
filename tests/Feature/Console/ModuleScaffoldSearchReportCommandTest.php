<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldSearchReportCommandTest extends TestCase
{
    public function test_reports_hits(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/alpha-manifest.json', json_encode([
            'package_name' => 'alpha',
            'display_name' => 'Alpha Tool',
            'description' => 'First tool',
        ]));

        File::put($dir.'/beta-manifest.json', json_encode([
            'package_name' => 'beta',
            'display_name' => 'Beta Tool',
            'description' => 'Second tool',
        ]));

        $this->assertSame(0, Artisan::call('module:scaffold-search-report', [
            'term' => 'alpha',
            '--path' => $dir,
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-search-report', [
            'term' => 'alpha',
            '--path' => $path,
        ]));
    }
}
