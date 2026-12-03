<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Http2;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Http2Test extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_disables_http2_for_site(): void
    {
        $site = Site::factory()->create(['http2' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttp2')
            ->with($site->username, false)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Http2::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.http2', false)
            ->assertSee('HTTP/2 is off.');
    }

    public function test_toggle_enables_http2_for_site(): void
    {
        $site = Site::factory()->create(['http2' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttp2')
            ->with($site->username, true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Http2::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.http2', true)
            ->assertSee('HTTP/2 is on.');
    }

    public function test_toggle_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['http2' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttp2')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Http2::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.http2', true)
            ->assertSee('Could not update HTTP/2.');
    }
}
