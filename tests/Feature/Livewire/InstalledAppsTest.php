<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\InstalledApps;
use App\Models\Module;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class InstalledAppsTest extends TestCase
{
    use RefreshDatabase;

    public function test_installed_matched_to_snapshot(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.6.0',
            'is_installed' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(InstalledApps::class)
            ->assertSee('WordPress')
            ->assertSee('6.6.0')
            ->assertSee('update 6.7.0');
    }

    public function test_no_update_badge_when_up_to_date(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.7.0',
            'is_installed' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(InstalledApps::class)
            ->assertSee('WordPress')
            ->assertDontSee('update');
    }

    public function test_offline_fallback(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.6.0',
            'is_installed' => true,
        ]);

        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(InstalledApps::class)
            ->assertSee('WordPress')
            ->assertSee('bundled');
    }

    public function test_uninstall_confirmation_shows(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.6.0',
            'is_installed' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(InstalledApps::class)
            ->call('requestUninstall', 'wordpress')
            ->assertSee('Uninstall WordPress')
            ->assertSee('6.6.0');
    }

    public function test_cancel_uninstall_does_not_remove(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.6.0',
            'is_installed' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(InstalledApps::class)
            ->call('requestUninstall', 'wordpress')
            ->call('cancelUninstall')
            ->assertSee('WordPress');
    }

    public function test_confirm_uninstall_removes_from_overview(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.6.0',
            'is_installed' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(InstalledApps::class)
            ->call('requestUninstall', 'wordpress')
            ->call('confirmUninstall')
            ->assertDontSee('WordPress');
    }
}
