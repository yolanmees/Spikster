<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\PageCache;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PageCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_shows_saved_ttl(): void
    {
        $site = Site::factory()->create(['page_cache_ttl' => 300]);

        Livewire::test(PageCache::class, ['site' => $site])
            ->assertSet('ttl', 300)
            ->assertSee('Full page cache');
    }

    public function test_save_updates_page_cache(): void
    {
        $site = Site::factory()->create(['page_cache_ttl' => 0]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setPageCache')
            ->with($site->username, 3600)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PageCache::class, ['site' => $site])
            ->set('ttl', 3600)
            ->call('save')
            ->assertSet('site.page_cache_ttl', 3600)
            ->assertSee('saved.');
    }

    public function test_save_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['page_cache_ttl' => 0]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setPageCache')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PageCache::class, ['site' => $site])
            ->set('ttl', 300)
            ->call('save')
            ->assertSet('site.page_cache_ttl', 0)
            ->assertSee('Could not save.');
    }
}
