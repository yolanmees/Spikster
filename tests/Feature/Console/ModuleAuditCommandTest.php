<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleAuditCommandTest extends TestCase
{
    public function test_audits_single_package(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['license' => 'MIT', 'category' => 'tools'],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:audit', ['package' => 'demo']));
    }

    public function test_reports_missing_fields(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => '',
            'author' => 'Spikster',
            'version' => '',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:audit', ['package' => 'demo']));
    }

    public function test_audits_all_packages(): void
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

        $this->assertSame(0, Artisan::call('module:audit'));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:audit', ['package' => 'missing']));
    }
}
