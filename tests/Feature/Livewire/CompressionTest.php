<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Compression;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CompressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_shows_saved_values(): void
    {
        $site = Site::factory()->create(['compression_mode' => 'gzip+brotli', 'browser_cache' => true]);

        Livewire::test(Compression::class, ['site' => $site])
            ->assertSet('mode', 'gzip+brotli')
            ->assertSet('browserCache', true)
            ->assertSee('Gzip and Brotli');
    }

    public function test_save_updates_compression_and_browser_cache(): void
    {
        $site = Site::factory()->create(['compression_mode' => 'gzip', 'browser_cache' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCompression')
            ->with($site->username, 'gzip+brotli', true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Compression::class, ['site' => $site])
            ->set('mode', 'gzip+brotli')
            ->set('browserCache', true)
            ->call('save')
            ->assertSet('site.compression_mode', 'gzip+brotli')
            ->assertSet('site.browser_cache', true)
            ->assertSee('saved.');
    }

    public function test_save_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['compression_mode' => 'gzip', 'browser_cache' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setCompression')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Compression::class, ['site' => $site])
            ->set('mode', 'off')
            ->call('save')
            ->assertSet('site.compression_mode', 'gzip')
            ->assertSee('Could not save.');
    }
}
