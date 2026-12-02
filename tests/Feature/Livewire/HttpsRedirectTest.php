<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\HttpsRedirect;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HttpsRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_enables_redirect_for_site(): void
    {
        $site = Site::factory()->create(['https_redirect' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttpsRedirect')
            ->with($site->username, true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(HttpsRedirect::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.https_redirect', true)
            ->assertSee('HTTP requests now redirect to HTTPS.');
    }

    public function test_toggle_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['https_redirect' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttpsRedirect')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(HttpsRedirect::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.https_redirect', false)
            ->assertSee('Could not update the redirect.');
    }
}
