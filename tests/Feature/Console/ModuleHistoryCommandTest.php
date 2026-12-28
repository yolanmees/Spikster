<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleHistoryCommandTest extends TestCase
{
    public function test_shows_package_history(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:history', ['package' => 'demo']));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:history', ['package' => 'missing']));
    }
}
