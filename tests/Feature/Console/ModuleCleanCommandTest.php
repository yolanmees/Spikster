<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleCleanCommandTest extends TestCase
{
    public function test_reports_cleanable_entries_without_writing(): void
    {
        $path = storage_path('app/test-clean.json');

        File::put($path, json_encode([
            ['name' => 'Demo', 'slug' => 'demo', 'version' => '1.0.0'],
            ['name' => '', 'slug' => '', 'version' => ''],
        ]));

        $this->assertSame(0, Artisan::call('module:clean', ['--path' => $path]));

        $contents = File::get($path);
        $this->assertStringContainsString('"slug":""', str_replace(' ', '', $contents));

        @unlink($path);
    }

    public function test_writes_cleaned_file_with_write_flag(): void
    {
        $path = storage_path('app/test-clean-write.json');

        File::put($path, json_encode([
            ['name' => 'Demo', 'slug' => 'demo', 'version' => '1.0.0', 'note' => ''],
            ['name' => '', 'slug' => '', 'version' => ''],
        ]));

        $this->assertSame(0, Artisan::call('module:clean', ['--path' => $path, '--write' => true]));

        $decoded = json_decode(File::get($path), true);
        $this->assertCount(1, $decoded);
        $this->assertArrayNotHasKey('note', $decoded[0]);

        @unlink($path);
    }

    public function test_fails_for_missing_file(): void
    {
        $this->assertSame(1, Artisan::call('module:clean', ['--path' => storage_path('app/missing.json')]));
    }
}
