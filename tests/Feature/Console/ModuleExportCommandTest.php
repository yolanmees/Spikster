<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleExportCommandTest extends TestCase
{
    public function test_exports_catalog_to_file(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'is_active' => true,
        ]);

        $path = sys_get_temp_dir().'/spikster-export-'.uniqid().'.json';

        $this->assertSame(0, Artisan::call('module:export', ['--path' => $path]));

        $this->assertFileExists($path);
        $data = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($data);
        $this->assertSame('demo', $data[0]['package_name']);

        unlink($path);
    }

    public function test_exports_to_stdout(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:export'));
    }
}
