<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\PreviewUrl;
use App\Models\Server;
use App\Models\Site;
use App\Services\DaemonService;
use App\Services\PreviewUrlService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PreviewUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_creates_preview_and_shows_url(): void
    {
        $server = Server::factory()->create(['ip' => '203.0.113.10']);
        $site = Site::factory()->forServer($server)->create(['preview_port' => null]);
        $port = PreviewUrlService::portFor($site);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setPreview')
            ->with($site->username, $site->php, $site->basepath, $port)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PreviewUrl::class, ['site' => $site])
            ->assertSee('No preview URL is active.')
            ->call('toggle')
            ->assertSet('site.preview_port', $port)
            ->assertSet('url', "http://203.0.113.10:{$port}/")
            ->assertSee('Preview URL enabled.');
    }

    public function test_toggle_removes_preview(): void
    {
        $site = Site::factory()->create(['preview_port' => 8123]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setPreview')
            ->with($site->username, $site->php, $site->basepath, 0)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PreviewUrl::class, ['site' => $site])
            ->assertSee('Remove preview')
            ->call('toggle')
            ->assertSet('site.preview_port', null)
            ->assertSee('Preview URL disabled.');
    }

    public function test_toggle_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['preview_port' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setPreview')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PreviewUrl::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.preview_port', null)
            ->assertSee('Could not enable the preview URL.');
    }
}
