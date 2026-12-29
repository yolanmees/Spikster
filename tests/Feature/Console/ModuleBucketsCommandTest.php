<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleBucketsCommandTest extends TestCase
{
    public function test_shows_buckets_for_downloads(): void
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
            'compatibility' => ['downloads' => 50],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:buckets', ['--by' => 'downloads', '--bins' => 3]));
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
            'compatibility' => ['rating' => 4.5, 'size' => 1024],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:buckets', ['--by' => 'rating']));
        $this->assertSame(0, Artisan::call('module:buckets', ['--by' => 'size']));
    }

    public function test_fails_for_unknown_field(): void
    {
        $this->assertSame(1, Artisan::call('module:buckets', ['--by' => 'unknown']));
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

        $this->assertSame(0, Artisan::call('module:buckets'));
    }
}
