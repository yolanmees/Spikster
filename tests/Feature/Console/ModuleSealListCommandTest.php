<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSealListCommandTest extends TestCase
{
    public function test_lists_seal_files(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        $seal = [
            'sha256' => hash('sha256', 'catalog data'),
            'key_id' => 'test-key',
            'signed_at' => '2026-01-01T00:00:00+00:00',
        ];
        File::put($dir.'/a.seal.json', json_encode($seal));

        $this->assertSame(0, Artisan::call('module:seal-list', ['--path' => $dir]));
    }

    public function test_reports_empty_directory(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        $this->assertSame(0, Artisan::call('module:seal-list', ['--path' => $dir]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:seal-list', ['--path' => $dir]));
    }
}
