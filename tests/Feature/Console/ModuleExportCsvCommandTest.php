<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleExportCsvCommandTest extends TestCase
{
    public function test_exports_csv_file(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['category' => 'tools'],
            'is_active' => true,
        ]);

        $path = storage_path('app/test-export.csv');

        $this->assertSame(0, Artisan::call('module:export-csv', ['--path' => $path]));
        $this->assertFileExists($path);

        $contents = File::get($path);
        $this->assertStringContainsString('name,slug,version,category', $contents);
        $this->assertStringContainsString('demo,demo,1.0.0,tools', $contents);

        @unlink($path);
    }

    public function test_exports_empty_catalog(): void
    {
        $path = storage_path('app/test-export-empty.csv');

        $this->assertSame(0, Artisan::call('module:export-csv', ['--path' => $path]));
        $this->assertFileExists($path);

        @unlink($path);
    }
}
