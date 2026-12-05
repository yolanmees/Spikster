<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\ReverseProxy;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReverseProxyTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_shows_saved_target(): void
    {
        $site = Site::factory()->create(['proxy_target' => 'http://127.0.0.1:3000']);

        Livewire::test(ReverseProxy::class, ['site' => $site])
            ->assertSet('target', 'http://127.0.0.1:3000')
            ->assertSee('Reverse proxy target');
    }

    public function test_save_updates_target(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setReverseProxy')
            ->with($site->username, 'http://localhost:8080')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ReverseProxy::class, ['site' => $site])
            ->set('target', 'http://localhost:8080')
            ->call('save')
            ->assertSet('site.proxy_target', 'http://localhost:8080')
            ->assertSee('saved.');
    }

    public function test_clear_removes_target(): void
    {
        $site = Site::factory()->create(['proxy_target' => 'http://127.0.0.1:3000']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setReverseProxy')
            ->with($site->username, '')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ReverseProxy::class, ['site' => $site])
            ->call('clear')
            ->assertSet('site.proxy_target', null)
            ->assertSet('target', '')
            ->assertSee('cleared.');
    }

    public function test_save_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['proxy_target' => 'http://127.0.0.1:3000']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setReverseProxy')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ReverseProxy::class, ['site' => $site])
            ->set('target', 'http://localhost:8080')
            ->call('save')
            ->assertSet('site.proxy_target', 'http://127.0.0.1:3000')
            ->assertSee('Could not save.');
    }

    public function test_unsafe_target_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setReverseProxy');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ReverseProxy::class, ['site' => $site])
            ->set('target', 'http://example.com:3000')
            ->call('save')
            ->assertSee('Use a local target');
    }
}
