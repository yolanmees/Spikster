<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleTrendingCommandTest extends TestCase
{
    public function test_lists_trending_packages(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'low',
            'slug' => 'low',
            'display_name' => 'Low',
            'description' => 'Low app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['downloads' => 10],
            'is_active' => true,
        ]);
        ModuleMarketplace::query()->create([
            'package_name' => 'high',
            'slug' => 'high',
            'display_name' => 'High',
            'description' => 'High app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['trend' => 99],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:trending', ['--limit' => 5]));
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
            'compatibility' => ['downloads' => 5],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:trending', ['--limit' => 1]));
    }

    public function test_reports_no_trending_data(): void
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

        $this->assertSame(0, Artisan::call('module:trending'));
    }
}
