<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\CanonicalHost;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CanonicalHostTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_sets_preferred_domain(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'canonical_mode' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCanonicalHost')
            ->with($site->username, 'example.com')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(CanonicalHost::class, ['site' => $site])
            ->set('mode', 'bare')
            ->call('save')
            ->assertSet('site.canonical_mode', 'bare')
            ->assertSee('Preferred domain saved.');
    }

    public function test_save_can_reset_preference(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'canonical_mode' => 'www']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCanonicalHost')
            ->with($site->username, '')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(CanonicalHost::class, ['site' => $site])
            ->set('mode', '')
            ->call('save')
            ->assertSet('site.canonical_mode', null)
            ->assertSee('Preferred domain reset.');
    }

    public function test_save_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'canonical_mode' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setCanonicalHost')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(CanonicalHost::class, ['site' => $site])
            ->set('mode', 'www')
            ->call('save')
            ->assertSet('site.canonical_mode', null)
            ->assertSee('Could not update the preferred domain.');
    }
}
