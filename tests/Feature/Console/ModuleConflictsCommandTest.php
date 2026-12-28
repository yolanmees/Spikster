<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleConflictsCommandTest extends TestCase
{
    public function test_reports_no_conflicts_for_clean_package(): void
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

        $this->assertSame(0, Artisan::call('module:conflicts', ['package' => 'clean-app']));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:conflicts', ['package' => 'missing']));
    }
}
