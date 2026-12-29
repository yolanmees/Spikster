<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleCountByCommandTest extends TestCase
{
    public function test_counts_by_category(): void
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

        $this->assertSame(0, Artisan::call('module:count-by', ['field' => 'category']));
    }

    public function test_counts_by_publisher(): void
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

        $this->assertSame(0, Artisan::call('module:count-by', ['field' => 'publisher']));
    }

    public function test_fails_for_unknown_field(): void
    {
        $this->assertSame(1, Artisan::call('module:count-by', ['field' => 'unknown']));
    }

    public function test_reports_empty_when_no_packages(): void
    {
        $this->assertSame(0, Artisan::call('module:count-by'));
    }
}
