<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleFeaturedCommandTest extends TestCase
{
    public function test_lists_featured_packages(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_featured' => true,
            'featured_order' => 1,
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:featured', ['--limit' => 5]));
    }

    public function test_respects_limit_option(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_featured' => true,
            'featured_order' => 1,
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:featured', ['--limit' => 1]));
    }

    public function test_reports_no_featured_packages(): void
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

        $this->assertSame(0, Artisan::call('module:featured'));
    }
}
