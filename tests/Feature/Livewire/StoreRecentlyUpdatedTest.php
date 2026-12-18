<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\StoreRecentlyUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class StoreRecentlyUpdatedTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_recently_updated_packages(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'pkg-a', 'display_name' => 'Package A', 'summary' => 'A', 'category' => 'Tool', 'version' => '1.0.0', 'published_at' => '2026-12-01T00:00:00Z'],
                    ['key' => 'pkg-b', 'display_name' => 'Package B', 'summary' => 'B', 'category' => 'CMS', 'version' => '2.0.0', 'published_at' => '2026-12-15T00:00:00Z'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreRecentlyUpdated::class)
            ->assertSee('Package B')
            ->assertSee('Package A');
    }

    public function test_shows_offline_banner_when_store_unreachable(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreRecentlyUpdated::class)
            ->assertSee('Store offline');
    }

    public function test_falls_back_to_bundled_catalog_when_offline(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreRecentlyUpdated::class)
            ->assertSee('WordPress');
    }
}
