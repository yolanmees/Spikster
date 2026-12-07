<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Opcache;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OpcacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_enables_opcache_for_site(): void
    {
        $site = Site::factory()->create(['opcache_enabled' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setOpcache')
            ->with($site->username, $site->php, true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Opcache::class, ['siteId' => $site->site_id])
            ->call('toggle')
            ->assertSee('OPcache is on for this site.')
            ->assertSee('On');

        $this->assertTrue($site->fresh()->opcache_enabled);
    }

    public function test_toggle_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['opcache_enabled' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setOpcache')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Opcache::class, ['siteId' => $site->site_id])
            ->call('toggle')
            ->assertSee('Could not update OPcache.');

        $this->assertFalse($site->fresh()->opcache_enabled);
    }

    public function test_toggle_can_turn_opcache_off(): void
    {
        $site = Site::factory()->create(['opcache_enabled' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setOpcache')
            ->with($site->username, $site->php, false)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Opcache::class, ['siteId' => $site->site_id])
            ->call('toggle')
            ->assertSee('OPcache is off for this site.');

        $this->assertFalse($site->fresh()->opcache_enabled);
    }
}
