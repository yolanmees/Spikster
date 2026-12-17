<?php

namespace Tests\Feature\Livewire;

use App\Livewire\StoreBrowser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class StoreBrowserTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_store_packages(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->assertSee('WordPress')
            ->assertSee('CMS');
    }

    public function test_shows_offline_banner_when_store_unreachable(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreBrowser::class)
            ->assertSee('Store is offline');
    }

    public function test_falls_back_to_bundled_catalog_when_offline(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreBrowser::class)
            ->assertSee('WordPress');
    }
}
