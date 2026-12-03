<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Hsts;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HstsTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_enables_hsts_for_site(): void
    {
        $site = Site::factory()->create(['hsts' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHsts')
            ->with($site->username, true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Hsts::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.hsts', true)
            ->assertSee('HSTS is on for HTTPS visitors.');
    }

    public function test_toggle_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['hsts' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHsts')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Hsts::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.hsts', false)
            ->assertSee('Could not update HSTS.');
    }
}
