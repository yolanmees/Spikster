<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleOrphansCommandTest extends TestCase
{
    public function test_reports_orphan_packages(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'incomplete',
            'slug' => 'incomplete',
            'display_name' => 'Incomplete',
            'description' => 'Incomplete app.',
            'author' => '',
            'version' => '',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:orphans'));
    }

    public function test_reports_no_orphans_when_complete(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'complete',
            'slug' => 'complete',
            'display_name' => 'Complete',
            'description' => 'Complete app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['category' => 'tools', 'license' => 'MIT'],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:orphans'));
    }

    public function test_reports_empty_when_no_packages(): void
    {
        $this->assertSame(0, Artisan::call('module:orphans'));
    }
}
