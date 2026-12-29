<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleOutliersCommandTest extends TestCase
{
    public function test_reports_outliers_when_present(): void
    {
        foreach ([1, 2, 3, 4, 100] as $value) {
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

        $this->assertSame(0, Artisan::call('module:outliers', ['--by' => 'downloads']));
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

        $this->assertSame(0, Artisan::call('module:outliers', ['--by' => 'rating']));
        $this->assertSame(0, Artisan::call('module:outliers', ['--by' => 'size']));
    }

    public function test_fails_for_unknown_field(): void
    {
        $this->assertSame(1, Artisan::call('module:outliers', ['--by' => 'unknown']));
    }

    public function test_reports_no_outliers(): void
    {
        foreach ([10, 11, 12, 13] as $value) {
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

        $this->assertSame(0, Artisan::call('module:outliers'));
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

        $this->assertSame(0, Artisan::call('module:outliers'));
    }
}
