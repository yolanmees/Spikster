<?php

namespace Tests\Feature\Console;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleOutdatedCommandTest extends TestCase
{
    public function test_lists_outdated_installed_modules(): void
    {
        Module::create([
            'name' => 'Demo',
            'alias' => 'demo',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '2.0.0',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:outdated'));
    }

    public function test_reports_up_to_date_when_no_outdated_modules(): void
    {
        Module::create([
            'name' => 'Demo',
            'alias' => 'demo',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:outdated'));
    }
}
