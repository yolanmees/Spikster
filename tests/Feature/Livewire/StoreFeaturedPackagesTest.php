<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\StoreFeaturedPackages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class StoreFeaturedPackagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_featured_packages(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0', 'featured' => true],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0', 'featured' => false],
                ],
            ], 200),
        ]);

        Livewire::test(StoreFeaturedPackages::class)
            ->assertSee('WordPress')
            ->assertDontSee('Static PHP');
    }

    public function test_shows_no_featured_message(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0', 'featured' => false],
                ],
            ], 200),
        ]);

        Livewire::test(StoreFeaturedPackages::class)
            ->assertSee('No featured packages');
    }

    public function test_shows_offline_banner_when_store_unreachable(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreFeaturedPackages::class)
            ->assertSee('Store offline');
    }
}
