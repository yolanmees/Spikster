<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\ProxyHeaders;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProxyHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_enables_proxy_headers_for_site(): void
    {
        $site = Site::factory()->create(['proxy_headers' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setProxyHeaders')
            ->with($site->username, true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ProxyHeaders::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.proxy_headers', true)
            ->assertSee('Proxy headers are on.');
    }

    public function test_toggle_disables_proxy_headers_for_site(): void
    {
        $site = Site::factory()->create(['proxy_headers' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setProxyHeaders')
            ->with($site->username, false)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ProxyHeaders::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.proxy_headers', false)
            ->assertSee('Proxy headers are off.');
    }

    public function test_toggle_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['proxy_headers' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setProxyHeaders')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ProxyHeaders::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.proxy_headers', false)
            ->assertSee('Could not update proxy headers.');
    }
}
