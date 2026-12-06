<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\RdpManager;
use App\Models\Server;
use App\Models\User;
use App\Services\RdpService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class RdpManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_install_queues_the_rdp_install(): void
    {
        $server = Server::factory()->create();
        $service = $this->createMock(RdpService::class);
        $service->expects($this->once())->method('install')
            ->with($this->callback(fn (Server $arg) => $arg->getKey() === $server->getKey()));
        $this->app->instance(RdpService::class, $service);

        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        Livewire::test(RdpManager::class, ['server_id' => $server->server_id])
            ->call('installRdp')
            ->assertSet('message', 'RDP install has been queued.')
            ->assertSet('error', false)
            ->assertSee('RDP install has been queued.')
            ->assertSet('isInstalling', false);
    }

    public function test_install_hides_service_errors(): void
    {
        $server = Server::factory()->create();
        $service = $this->createMock(RdpService::class);
        $service->method('install')->willThrowException(new RuntimeException('secret daemon detail'));
        $this->app->instance(RdpService::class, $service);

        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        Livewire::test(RdpManager::class, ['server_id' => $server->server_id])
            ->call('installRdp')
            ->assertSet('error', true)
            ->assertSee('Could not queue the RDP install.')
            ->assertDontSee('secret daemon detail');
    }

    public function test_install_is_denied_without_permission(): void
    {
        $server = Server::factory()->create();
        $service = $this->createMock(RdpService::class);
        $service->expects($this->never())->method('install');
        $this->app->instance(RdpService::class, $service);

        $this->actingAs(User::factory()->create()->assignRole('Customer'));

        Livewire::test(RdpManager::class, ['server_id' => $server->server_id])
            ->call('installRdp')
            ->assertForbidden();
    }
}
