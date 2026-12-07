<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\CachePurge;
use App\Models\Site;
use App\Services\CachePurgeService;
use App\Services\CloudflareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CachePurgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_purge_button_purges_cache_for_site(): void
    {
        $site = Site::factory()->create();

        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(true);
        $this->app->instance(CloudflareService::class, $cloudflare);

        $purge = $this->createMock(CachePurgeService::class);
        $purge->expects($this->once())
            ->method('purge')
            ->with($this->callback(fn (Site $arg) => $arg->site_id === $site->site_id))
            ->willReturn(true);
        $this->app->instance(CachePurgeService::class, $purge);

        Livewire::test(CachePurge::class, ['site' => $site])
            ->assertSet('configured', true)
            ->call('purge')
            ->assertSet('busy', false)
            ->assertSee('Cache purged for this site.');
    }

    public function test_failed_purge_shows_error_message(): void
    {
        $site = Site::factory()->create();

        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(true);
        $this->app->instance(CloudflareService::class, $cloudflare);

        $purge = $this->createMock(CachePurgeService::class);
        $purge->method('purge')->willReturn(false);
        $this->app->instance(CachePurgeService::class, $purge);

        Livewire::test(CachePurge::class, ['site' => $site])
            ->call('purge')
            ->assertSee('Could not purge the cache.');
    }

    public function test_unconfigured_cloudflare_does_not_purge(): void
    {
        $site = Site::factory()->create();

        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(false);
        $this->app->instance(CloudflareService::class, $cloudflare);

        $purge = $this->createMock(CachePurgeService::class);
        $purge->expects($this->never())->method('purge');
        $this->app->instance(CachePurgeService::class, $purge);

        Livewire::test(CachePurge::class, ['site' => $site])
            ->assertSet('configured', false)
            ->call('purge')
            ->assertSee('Add a Cloudflare token in Settings first.');
    }
}
