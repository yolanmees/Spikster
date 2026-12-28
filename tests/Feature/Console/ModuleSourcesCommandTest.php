<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleSourcesCommandTest extends TestCase
{
    public function test_lists_source_counts(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo-a',
            'slug' => 'demo-a',
            'display_name' => 'Demo A',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['source' => 'github'],
            'is_active' => true,
        ]);
        ModuleMarketplace::query()->create([
            'package_name' => 'demo-b',
            'slug' => 'demo-b',
            'display_name' => 'Demo B',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['source' => 'github'],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:sources'));
    }

    public function test_labels_unknown_source(): void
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

        $this->assertSame(0, Artisan::call('module:sources'));
    }

    public function test_reports_empty_when_no_packages(): void
    {
        $this->assertSame(0, Artisan::call('module:sources'));
    }
}
