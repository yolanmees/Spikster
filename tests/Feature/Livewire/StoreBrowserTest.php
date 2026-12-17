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

    public function test_install_dispatches_error_on_download_failure(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        config(['store.url' => 'http://nonexistent.test']);

        Livewire::test(StoreBrowser::class)
            ->call('install', 'wordpress', '6.7.0', str_repeat('a', 64), 'invalid-sig')
            ->assertDispatched('notify');
    }

    public function test_install_dispatches_error_on_bad_signature(): void
    {
        $content = 'test archive';
        $sha256 = hash('sha256', $content);

        Http::fake([
            '*/download' => Http::response(['download_url' => 'http://test.com/archive', 'sha256' => $sha256], 200),
            'http://test.com/archive' => Http::response($content, 200),
        ]);

        config(['store.url' => 'http://test.com', 'store.public_key' => '']);

        Livewire::test(StoreBrowser::class)
            ->call('install', 'wordpress', '6.7.0', $sha256, 'invalid-sig')
            ->assertDispatched('notify');
    }

    public function test_update_dispatches_error_on_download_failure(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        config(['store.url' => 'http://nonexistent.test']);

        Livewire::test(StoreBrowser::class)
            ->call('update', 'wordpress', '6.8.0', str_repeat('a', 64), 'invalid-sig', '6.7.0')
            ->assertDispatched('notify');
    }
}
