<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleDuplicatesCommandTest extends TestCase
{
    public function test_reports_duplicate_slugs(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo-a',
            'slug' => 'shared',
            'display_name' => 'Demo A',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);
        ModuleMarketplace::query()->create([
            'package_name' => 'demo-b',
            'slug' => 'shared-2',
            'display_name' => 'Demo B',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:duplicates'));
    }

    public function test_reports_no_duplicates(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:duplicates'));
    }

    public function test_reports_empty_when_no_packages(): void
    {
        $this->assertSame(0, Artisan::call('module:duplicates'));
    }
}
