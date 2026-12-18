<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\StoreAvailableUpdates;
use App\Models\Module;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class StoreAvailableUpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_available_update(): void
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
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->assertSee('WordPress')
            ->assertSee('6.6.0')
            ->assertSee('6.7.0');
    }

    public function test_shows_no_updates_when_up_to_date(): void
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
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->assertSee('All packages are up to date');
    }

    public function test_shows_offline_banner_when_store_unreachable(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->assertSee('Store offline');
    }

    public function test_falls_back_to_bundled_catalog_when_offline(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->assertSee('All packages are up to date');
    }
}
