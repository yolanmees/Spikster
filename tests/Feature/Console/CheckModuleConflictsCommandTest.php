<?php

namespace Tests\Feature\Console;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CheckModuleConflictsCommandTest extends TestCase
{
    public function test_reports_no_conflicts_for_unused_package(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'clean-app',
            'slug' => 'clean-app',
            'display_name' => 'Clean App',
            'description' => 'Clean app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:check-conflicts', ['package' => 'clean-app']));
    }

    public function test_reports_conflict_for_installed_package(): void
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

        $this->assertSame(1, Artisan::call('module:check-conflicts', ['package' => 'demo']));
    }
}
