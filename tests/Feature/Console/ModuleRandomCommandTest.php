<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleRandomCommandTest extends TestCase
{
    public function test_shows_random_packages(): void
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

        $this->assertSame(0, Artisan::call('module:random', ['--limit' => 1, '--seed' => 1]));
    }

    public function test_filters_by_category(): void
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

        $this->assertSame(0, Artisan::call('module:random', ['--category' => 'tools', '--seed' => 1]));
    }

    public function test_reports_no_packages(): void
    {
        $this->assertSame(0, Artisan::call('module:random'));
    }
}
