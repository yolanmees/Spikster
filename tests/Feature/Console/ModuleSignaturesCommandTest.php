<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSignaturesCommandTest extends TestCase
{
    public function test_lists_signature_files(): void
    {
        $dir = sys_get_temp_dir().'/sigs-'.uniqid();
        File::makeDirectory($dir);

        $sigJson = json_encode(['key_id' => 'test-key', 'signed_at' => '2026-01-01T00:00:00+00:00']);
        File::put($dir.'/a.sig', $sigJson);
        File::put($dir.'/b.sig', json_encode(['key_id' => 'other-key']));

        $this->assertSame(0, Artisan::call('module:signatures', ['--path' => $dir]));
    }

    public function test_reports_empty_directory(): void
    {
        $dir = sys_get_temp_dir().'/sigs-'.uniqid();
        File::makeDirectory($dir);

        $this->assertSame(0, Artisan::call('module:signatures', ['--path' => $dir]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:signatures', ['--path' => $dir]));
    }
}
