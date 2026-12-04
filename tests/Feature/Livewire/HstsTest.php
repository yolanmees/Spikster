<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Hsts;
use App\Models\Site;
use App\Services\DaemonService;
use App\Services\HstsService;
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
            ->with($site->username, true, HstsService::DEFAULT_MAX_AGE)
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

    public function test_max_age_can_be_saved(): void
    {
        $site = Site::factory()->create(['hsts' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHsts')
            ->with($site->username, true, 1200)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Hsts::class, ['site' => $site])
            ->assertSet('maxAge', HstsService::DEFAULT_MAX_AGE)
            ->set('maxAge', 1200)
            ->call('saveMaxAge')
            ->assertSet('site.hsts_max_age', 1200)
            ->assertSee('HSTS max age is now 1200 seconds.');
    }

    public function test_max_age_keeps_old_value_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['hsts' => true, 'hsts_max_age' => 600]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHsts')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Hsts::class, ['site' => $site])
            ->set('maxAge', 1200)
            ->call('saveMaxAge')
            ->assertSet('site.hsts_max_age', 600)
            ->assertSet('maxAge', 600)
            ->assertSee('Could not update HSTS max age.');
    }

    public function test_invalid_max_age_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHsts');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Hsts::class, ['site' => $site])
            ->set('maxAge', -1)
            ->call('saveMaxAge')
            ->assertHasErrors('maxAge');
    }
}
