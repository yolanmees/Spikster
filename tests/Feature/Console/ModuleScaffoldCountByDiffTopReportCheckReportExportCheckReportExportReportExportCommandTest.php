<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldCountByDiffTopReportCheckReportExportCheckReportExportReportExportCommandTest extends TestCase
{
    public function test_exports_json_to_file(): void
    {
        $base = sys_get_temp_dir().'/scaffolds-base-'.uniqid();
        $against = sys_get_temp_dir().'/scaffolds-against-'.uniqid();
        File::makeDirectory($base);
        File::makeDirectory($against);

        File::put($base.'/a-manifest.json', json_encode([
            'package_name' => 'a',
            'category' => 'tools',
        ]));

        File::put($against.'/b-manifest.json', json_encode([
            'package_name' => 'b',
            'category' => 'cms',
        ]));

        $out = tempnam(sys_get_temp_dir(), 'out');

        $this->assertSame(0, Artisan::call('module:scaffold-count-by-diff-top-report-check-report-export-check-report-export-report-export', [
            '--path' => $base,
            '--against' => $against,
            '--group' => 'category',
            '--limit' => 10,
            '--out' => $out,
            '--format' => 'json',
        ]));

        $this->assertFileExists($out);
        $data = json_decode(File::get($out), true);
        $this->assertIsArray($data);
        $this->assertTrue($data['valid']);
    }

    public function test_exports_csv_to_stdout(): void
    {
        $base = sys_get_temp_dir().'/scaffolds-base-'.uniqid();
        $against = sys_get_temp_dir().'/scaffolds-against-'.uniqid();
        File::makeDirectory($base);
        File::makeDirectory($against);

        $this->assertSame(0, Artisan::call('module:scaffold-count-by-diff-top-report-check-report-export-check-report-export-report-export', [
            '--path' => $base,
            '--against' => $against,
            '--group' => 'category',
            '--limit' => 10,
            '--format' => 'csv',
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $against = '/tmp/does-not-exist-2-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-count-by-diff-top-report-check-report-export-check-report-export-report-export', [
            '--path' => $path,
            '--against' => $against,
        ]));
    }
}
