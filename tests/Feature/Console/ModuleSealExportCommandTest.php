<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSealExportCommandTest extends TestCase
{
    public function test_exports_json_to_file(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        $seal = [
            'sha256' => hash('sha256', 'catalog data'),
            'key_id' => 'test-key',
            'signed_at' => '2026-01-01T00:00:00+00:00',
        ];
        File::put($dir.'/a.seal.json', json_encode($seal));

        $out = tempnam(sys_get_temp_dir(), 'out');

        $this->assertSame(0, Artisan::call('module:seal-export', [
            '--path' => $dir,
            '--out' => $out,
            '--format' => 'json',
        ]));

        $this->assertFileExists($out);
        $data = json_decode(File::get($out), true);
        $this->assertIsArray($data);
        $this->assertCount(1, $data);
    }

    public function test_exports_csv_to_stdout(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        $seal = [
            'sha256' => hash('sha256', 'catalog data'),
            'key_id' => 'test-key',
            'signed_at' => '2026-01-01T00:00:00+00:00',
        ];
        File::put($dir.'/a.seal.json', json_encode($seal));

        $this->assertSame(0, Artisan::call('module:seal-export', [
            '--path' => $dir,
            '--format' => 'csv',
        ]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:seal-export', ['--path' => $dir]));
    }
}
