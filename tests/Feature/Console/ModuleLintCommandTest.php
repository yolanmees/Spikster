<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleLintCommandTest extends TestCase
{
    public function test_reports_lint_issues_for_json(): void
    {
        $path = storage_path('app/test-lint.json');

        File::put($path, json_encode([
            ['name' => 'Demo', 'slug' => 'demo', 'version' => '1.0.0', 'homepage' => 'not-a-url'],
            ['name' => 'Demo 2', 'slug' => 'demo', 'version' => 'bad', 'homepage' => 'https://example.com'],
        ]));

        $this->assertSame(0, Artisan::call('module:lint', ['--path' => $path]));

        @unlink($path);
    }

    public function test_reports_no_issues_for_clean_file(): void
    {
        $path = storage_path('app/test-lint-clean.json');

        File::put($path, json_encode([
            ['name' => 'Demo', 'slug' => 'demo', 'version' => '1.0.0', 'homepage' => 'https://example.com'],
        ]));

        $this->assertSame(0, Artisan::call('module:lint', ['--path' => $path]));

        @unlink($path);
    }

    public function test_fails_for_missing_file(): void
    {
        $this->assertSame(1, Artisan::call('module:lint', ['--path' => storage_path('app/missing.json')]));
    }

    public function test_fails_for_unsupported_type(): void
    {
        $path = storage_path('app/test-lint.txt');

        File::put($path, 'hello');

        $this->assertSame(1, Artisan::call('module:lint', ['--path' => $path]));

        @unlink($path);
    }
}
