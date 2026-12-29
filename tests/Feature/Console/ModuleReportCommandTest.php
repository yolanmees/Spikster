<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleReportCommandTest extends TestCase
{
    public function test_shows_report_with_data(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['category' => 'tools', 'license' => 'MIT', 'downloads' => 5],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:report', ['--limit' => 5]));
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
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:report', ['--limit' => 1]));
    }

    public function test_reports_empty_catalog(): void
    {
        $this->assertSame(0, Artisan::call('module:report'));
    }
}
