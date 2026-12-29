<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleAvgByCommandTest extends TestCase
{
    public function test_averages_by_category(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['category' => 'tools', 'downloads' => 10],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:avg-by', ['--by' => 'downloads', '--group' => 'category']));
    }

    public function test_supports_rating_and_size(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['category' => 'tools', 'rating' => 4.5, 'size' => 1024],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:avg-by', ['--by' => 'rating']));
        $this->assertSame(0, Artisan::call('module:avg-by', ['--by' => 'size']));
    }

    public function test_fails_for_unknown_numeric_field(): void
    {
        $this->assertSame(1, Artisan::call('module:avg-by', ['--by' => 'unknown']));
    }

    public function test_fails_for_unknown_grouping_field(): void
    {
        $this->assertSame(1, Artisan::call('module:avg-by', ['--group' => 'unknown']));
    }

    public function test_reports_no_data(): void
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

        $this->assertSame(0, Artisan::call('module:avg-by'));
    }
}
