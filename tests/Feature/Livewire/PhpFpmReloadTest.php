<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\PhpFpmReload;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PhpFpmReloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_reload_calls_daemon_and_shows_success(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('reloadSitePHP')
            ->with($site->username, $site->php)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PhpFpmReload::class, ['siteId' => $site->site_id])
            ->call('reload')
            ->assertSee('PHP FPM reloaded for this site version.')
            ->assertSee('PHP '.$site->php);
    }

    public function test_reload_shows_error_when_daemon_fails(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('reloadSitePHP')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PhpFpmReload::class, ['siteId' => $site->site_id])
            ->call('reload')
            ->assertSee('Could not reload PHP FPM.');
    }

    public function test_panel_site_shows_error(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('reloadSitePHP');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PhpFpmReload::class, ['siteId' => $site->site_id])
            ->call('reload')
            ->assertSee('Cannot reload PHP FPM for the panel site');
    }
}
