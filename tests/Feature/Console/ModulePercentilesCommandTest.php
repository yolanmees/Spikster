<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModulePercentilesCommandTest extends TestCase
{
    public function test_shows_percentiles_for_downloads(): void
    {
        foreach ([10, 20, 30, 40, 50] as $value) {
            ModuleMarketplace::query()->create([
                'package_name' => 'pkg-'.$value,
                'slug' => 'pkg-'.$value,
                'display_name' => 'Pkg '.$value,
                'description' => 'Demo app.',
                'author' => 'Spikster',
                'version' => '1.0.0',
                'compatibility' => ['downloads' => $value],
                'is_active' => true,
            ]);
        }

        $this->assertSame(0, Artisan::call('module:percentiles', ['--by' => 'downloads']));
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

        $this->assertSame(0, Artisan::call('module:percentiles', ['--by' => 'rating']));
        $this->assertSame(0, Artisan::call('module:percentiles', ['--by' => 'size']));
    }

    public function test_fails_for_unknown_field(): void
    {
        $this->assertSame(1, Artisan::call('module:percentiles', ['--by' => 'unknown']));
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

        $this->assertSame(0, Artisan::call('module:percentiles'));
    }
}
