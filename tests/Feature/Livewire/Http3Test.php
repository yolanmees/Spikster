<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Http3;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Http3Test extends TestCase
{
    use RefreshDatabase;

    public function test_mount_shows_warning_when_nginx_has_no_quic(): void
    {
        $site = Site::factory()->create(['http3' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('nginxSupportsQuic')
            ->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Http3::class, ['site' => $site])
            ->assertSet('quicSupported', false)
            ->assertSee('nginx has no QUIC support.');
    }

    public function test_toggle_disables_http3_for_site(): void
    {
        $site = Site::factory()->create(['http3' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttp3')
            ->with($site->username, false)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Http3::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.http3', false)
            ->assertSee('HTTP/3 is off.');
    }

    public function test_toggle_enables_http3_for_site(): void
    {
        $site = Site::factory()->create(['http3' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttp3')
            ->with($site->username, true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Http3::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.http3', true)
            ->assertSee('HTTP/3 is on.');
    }

    public function test_toggle_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['http3' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttp3')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Http3::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.http3', true)
            ->assertSee('Could not update HTTP/3.');
    }
}
