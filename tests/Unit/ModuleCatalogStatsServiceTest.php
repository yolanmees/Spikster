<?php

namespace Tests\Unit;

use App\Models\ModuleMarketplace;
use App\Services\ModuleCatalogStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleCatalogStatsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_counts_active_packages_and_downloads(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'alpha',
            'slug' => 'alpha',
            'display_name' => 'Alpha',
            'description' => 'Alpha app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'category' => 'tools',
            'downloads' => 10,
            'rating' => 4.5,
            'is_active' => true,
        ]);

        ModuleMarketplace::query()->create([
            'package_name' => 'beta',
            'slug' => 'beta',
            'display_name' => 'Beta',
            'description' => 'Beta app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'category' => 'tools',
            'downloads' => 5,
            'rating' => 3.5,
            'is_active' => false,
        ]);

        $summary = app(ModuleCatalogStatsService::class)->summary();

        $this->assertSame(2, $summary['total_packages']);
        $this->assertSame(1, $summary['active_packages']);
        $this->assertSame(10, $summary['total_downloads']);
        $this->assertSame(4.5, $summary['average_rating']);
        $this->assertSame(['tools' => 1], $summary['by_category']);
    }
}
