<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleCatalogStatsCommandTest extends TestCase
{
    public function test_prints_catalog_stats(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'stats-app',
            'slug' => 'stats-app',
            'display_name' => 'Stats App',
            'description' => 'Stats app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'category' => 'tools',
            'downloads' => 7,
            'rating' => 4.0,
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:catalog-stats'));
    }
}
