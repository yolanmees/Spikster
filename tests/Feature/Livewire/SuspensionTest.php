<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Suspension;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SuspensionTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_suspends_site(): void
    {
        $site = Site::factory()->create(['suspended' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSuspended')
            ->with($site->username, true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Suspension::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.suspended', true)
            ->assertSee('Site suspended.');
    }

    public function test_toggle_reactivates_site(): void
    {
        $site = Site::factory()->create(['suspended' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSuspended')
            ->with($site->username, false)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Suspension::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.suspended', false)
            ->assertSee('Site reactivated.');
    }

    public function test_toggle_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['suspended' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setSuspended')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Suspension::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.suspended', false)
            ->assertSee('Could not update site suspension.');
    }
}
