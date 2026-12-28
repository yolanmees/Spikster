<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleIconsCommandTest extends TestCase
{
    public function test_shows_icons_for_package(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['icon' => 'https://example.com/icon.png'],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:icons', ['package' => 'demo']));
    }

    public function test_reports_no_icons_when_absent(): void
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

        $this->assertSame(0, Artisan::call('module:icons', ['package' => 'demo']));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:icons', ['package' => 'missing']));
    }

    public function test_lists_all_packages_when_no_argument(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['icons' => ['https://example.com/icon.png']],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:icons'));
    }
}
