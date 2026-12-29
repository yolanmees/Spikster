<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleNormalizeCommandTest extends TestCase
{
    public function test_reports_normalization_changes(): void
    {
        $path = storage_path('app/test-normalize.json');

        File::put($path, json_encode([
            ['name' => 'Demo', 'slug' => 'Hello World', 'version' => '1.0.0'],
            ['name' => 'Dup', 'slug' => 'dup', 'version' => '1.0.0'],
            ['name' => 'Dup 2', 'slug' => 'DUP', 'version' => '1.0.0'],
        ]));

        $this->assertSame(0, Artisan::call('module:normalize', ['--path' => $path]));

        @unlink($path);
    }

    public function test_writes_normalized_file_with_write_flag(): void
    {
        $path = storage_path('app/test-normalize-write.json');

        File::put($path, json_encode([
            ['name' => 'Demo', 'slug' => 'Hello World', 'version' => '1.0.0'],
        ]));

        $this->assertSame(0, Artisan::call('module:normalize', ['--path' => $path, '--write' => true]));

        $decoded = json_decode(File::get($path), true);
        $this->assertSame('hello-world', $decoded[0]['slug']);

        @unlink($path);
    }

    public function test_fails_for_missing_file(): void
    {
        $this->assertSame(1, Artisan::call('module:normalize', ['--path' => storage_path('app/missing.json')]));
    }
}
