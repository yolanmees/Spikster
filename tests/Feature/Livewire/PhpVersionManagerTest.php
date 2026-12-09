<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\PhpVersionManager;
use App\Models\Server;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PhpVersionManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_install_calls_daemon(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('installPhpVersion')->with('8.4')->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PhpVersionManager::class, ['serverId' => $server->server_id])
            ->set('installed', ['8.1', '8.2', '8.3'])
            ->call('install', '8.4')
            ->assertSee('PHP 8.4 installed.');
    }

    public function test_remove_blocked_when_sites_use_version(): void
    {
        $site = Site::factory()->create(['php' => '8.2', 'domain' => 'example.com']);
        $serverId = $site->server_id;
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('removePhpVersion');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PhpVersionManager::class, ['serverId' => $serverId])
            ->call('remove', '8.2')
            ->assertSee('Cannot remove PHP 8.2')
            ->assertSee('example.com');
    }

    public function test_remove_calls_daemon_when_unused(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('removePhpVersion')->with('8.3')->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PhpVersionManager::class, ['serverId' => $server->server_id])
            ->set('installed', ['8.1', '8.2', '8.3', '8.4'])
            ->call('remove', '8.3')
            ->assertSee('PHP 8.3 removed.');
    }
}
