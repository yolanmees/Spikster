<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleCompatibilityCommandTest extends TestCase
{
    public function test_compatible_package_passes(): void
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

        $this->assertSame(0, Artisan::call('module:compatibility', ['package' => 'clean-app']));
    }
}
