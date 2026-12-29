<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleImportCheckCommandTest extends TestCase
{
    public function test_validates_json_file(): void
    {
        $path = storage_path('app/test-import.json');

        File::put($path, json_encode([
            ['name' => 'Demo', 'slug' => 'demo', 'version' => '1.0.0'],
            ['name' => 'Broken', 'slug' => 'broken'],
        ]));

        $this->assertSame(0, Artisan::call('module:import-check', ['--path' => $path]));

        @unlink($path);
    }

    public function test_validates_csv_file(): void
    {
        $path = storage_path('app/test-import.csv');

        File::put($path, "name,slug,version\nDemo,demo,1.0.0\nBroken,broken,\n");

        $this->assertSame(0, Artisan::call('module:import-check', ['--path' => $path]));

        @unlink($path);
    }

    public function test_fails_for_missing_file(): void
    {
        $this->assertSame(1, Artisan::call('module:import-check', ['--path' => storage_path('app/missing.json')]));
    }

    public function test_fails_for_unsupported_type(): void
    {
        $path = storage_path('app/test-import.txt');

        File::put($path, 'hello');

        $this->assertSame(1, Artisan::call('module:import-check', ['--path' => $path]));

        @unlink($path);
    }
}
