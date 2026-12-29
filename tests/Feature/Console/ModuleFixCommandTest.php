<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleFixCommandTest extends TestCase
{
    public function test_reports_fixes_without_writing(): void
    {
        $path = storage_path('app/test-fix.json');

        File::put($path, json_encode([
            ['name' => ' Demo ', 'slug' => 'demo', 'version' => 'v1.0.0'],
            ['name' => 'Dup', 'slug' => 'dup', 'version' => '1.0.0'],
            ['name' => 'Dup 2', 'slug' => 'dup', 'version' => '1.0.0'],
        ]));

        $this->assertSame(0, Artisan::call('module:fix', ['--path' => $path]));

        $contents = File::get($path);
        $this->assertStringContainsString(' Demo ', $contents);

        @unlink($path);
    }

    public function test_writes_fixes_with_write_flag(): void
    {
        $path = storage_path('app/test-fix-write.json');

        File::put($path, json_encode([
            ['name' => ' Demo ', 'slug' => 'demo', 'version' => 'v1.0.0'],
        ]));

        $this->assertSame(0, Artisan::call('module:fix', ['--path' => $path, '--write' => true]));

        $contents = File::get($path);
        $this->assertStringContainsString('"name": "Demo"', $contents);
        $this->assertStringContainsString('"version": "1.0.0"', $contents);

        @unlink($path);
    }

    public function test_fails_for_missing_file(): void
    {
        $this->assertSame(1, Artisan::call('module:fix', ['--path' => storage_path('app/missing.json')]));
    }
}
