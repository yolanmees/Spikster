<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleFormatCommandTest extends TestCase
{
    public function test_prints_formatted_json_to_stdout(): void
    {
        $path = storage_path('app/test-format.json');

        File::put($path, '{"b":2,"a":1}');

        $this->assertSame(0, Artisan::call('module:format', ['--path' => $path]));

        @unlink($path);
    }

    public function test_formats_in_place(): void
    {
        $path = storage_path('app/test-format-inplace.json');

        File::put($path, '{"b":2,"a":1}');

        $this->assertSame(0, Artisan::call('module:format', ['--path' => $path, '--in-place' => true]));

        $this->assertStringContainsString('"a": 1', File::get($path));

        @unlink($path);
    }

    public function test_fails_for_missing_file(): void
    {
        $this->assertSame(1, Artisan::call('module:format', ['--path' => storage_path('app/missing.json')]));
    }

    public function test_fails_for_invalid_json(): void
    {
        $path = storage_path('app/test-format-invalid.json');

        File::put($path, '{bad json');

        $this->assertSame(1, Artisan::call('module:format', ['--path' => $path]));

        @unlink($path);
    }
}
