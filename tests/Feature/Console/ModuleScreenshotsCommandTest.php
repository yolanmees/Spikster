<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleScreenshotsCommandTest extends TestCase
{
    public function test_shows_screenshots_when_present(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['screenshots' => ['https://example.com/1.png', 'https://example.com/2.png']],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:screenshots', ['package' => 'demo']));
    }

    public function test_reports_no_screenshots_when_absent(): void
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

        $this->assertSame(0, Artisan::call('module:screenshots', ['package' => 'demo']));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:screenshots', ['package' => 'missing']));
    }
}
