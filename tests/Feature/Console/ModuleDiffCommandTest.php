<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleDiffCommandTest extends TestCase
{
    public function test_shows_upgrade_when_available(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '2.0.0',
            'compatibility' => ['installed_version' => '1.0.0', 'latest_version' => '2.0.0'],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:diff', ['package' => 'demo']));
    }

    public function test_reports_no_upgrade_when_equal(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['installed_version' => '1.0.0', 'latest_version' => '1.0.0'],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:diff', ['package' => 'demo']));
    }

    public function test_reports_no_version_data(): void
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

        $this->assertSame(0, Artisan::call('module:diff', ['package' => 'demo']));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:diff', ['package' => 'missing']));
    }
}
