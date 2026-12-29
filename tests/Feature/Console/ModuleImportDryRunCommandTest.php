<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleImportDryRunCommandTest extends TestCase
{
    public function test_simulates_import_for_json(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'existing',
            'slug' => 'existing',
            'display_name' => 'Existing',
            'description' => 'Existing app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);

        $path = storage_path('app/test-dry-run.json');

        File::put($path, json_encode([
            ['name' => 'New', 'slug' => 'new', 'version' => '1.0.0'],
            ['name' => 'Existing', 'slug' => 'existing', 'version' => '2.0.0'],
            ['name' => 'Dup', 'slug' => 'dup', 'version' => '1.0.0'],
            ['name' => 'Dup', 'slug' => 'dup', 'version' => '1.0.0'],
        ]));

        $this->assertSame(0, Artisan::call('module:import-dry-run', ['--path' => $path]));

        @unlink($path);
    }

    public function test_simulates_import_for_csv(): void
    {
        $path = storage_path('app/test-dry-run.csv');

        File::put($path, "name,slug,version\nNew,new,1.0.0\n");

        $this->assertSame(0, Artisan::call('module:import-dry-run', ['--path' => $path]));

        @unlink($path);
    }

    public function test_fails_for_missing_file(): void
    {
        $this->assertSame(1, Artisan::call('module:import-dry-run', ['--path' => storage_path('app/missing.json')]));
    }
}
