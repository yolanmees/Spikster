<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Composer;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ComposerTest extends TestCase
{
    use RefreshDatabase;

    public function test_run_shows_the_daemon_output(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runComposer')
            ->with($site->username, 'update')
            ->willReturn(['success' => true, 'output' => 'Nothing to update']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Composer::class, ['siteId' => $site->site_id])
            ->set('action', 'update')
            ->call('run')
            ->assertSee('Composer update finished.')
            ->assertSee('Nothing to update');
    }

    public function test_failed_run_shows_the_error(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runComposer')->willReturn(['success' => false, 'output' => 'composer: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Composer::class, ['siteId' => $site->site_id])
            ->call('run')
            ->assertSee('Composer install failed.')
            ->assertSee('composer: not found');
    }

    public function test_unsafe_action_never_reaches_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runComposer');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Composer::class, ['siteId' => $site->site_id])
            ->set('action', 'install; rm -rf /')
            ->call('run')
            ->assertSee('Invalid Composer action');
    }
}
