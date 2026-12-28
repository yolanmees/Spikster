<?php

namespace Tests\Console;

use App\Models\ModuleMarketplace;
use Tests\TestCase;

class ModuleCompareTest extends TestCase
{
    public function test_compares_packages_command(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'alpha',
            'slug' => 'alpha',
            'display_name' => 'Alpha',
            'description' => 'Alpha app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'is_active' => true,
        ]);

        $this->artisan('module:compare', ['packages' => 'alpha'])
            ->expectsOutputToContain('Alpha')
            ->assertExitCode(0);
    }
}
