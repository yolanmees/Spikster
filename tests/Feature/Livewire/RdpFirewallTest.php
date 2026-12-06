<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\RdpManager;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\RdpService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class RdpFirewallTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_open_firewall_queues_the_action_for_the_site_server(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->forServer($server)->create();
        $service = $this->createMock(RdpService::class);
        $service->expects($this->once())->method('allowFirewall')
            ->with($this->callback(fn (Site $arg) => $arg->getKey() === $site->getKey()));
        $this->app->instance(RdpService::class, $service);

        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        Livewire::test(RdpManager::class, ['server_id' => $server->server_id])
            ->call('openFirewall', $site->site_id)
            ->assertSet('message', 'Port 3389 has been opened on the site server.')
            ->assertSet('error', false)
            ->assertSet('isOpeningFirewall', false);
    }

    public function test_open_firewall_hides_service_errors(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->forServer($server)->create();
        $service = $this->createMock(RdpService::class);
        $service->method('allowFirewall')->willThrowException(new RuntimeException('secret daemon detail'));
        $this->app->instance(RdpService::class, $service);

        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        Livewire::test(RdpManager::class, ['server_id' => $server->server_id])
            ->call('openFirewall', $site->site_id)
            ->assertSet('error', true)
            ->assertSee('Could not open port 3389.')
            ->assertDontSee('secret daemon detail');
    }

    public function test_open_firewall_is_denied_without_server_permission(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->forServer($server)->create();
        $service = $this->createMock(RdpService::class);
        $service->expects($this->never())->method('allowFirewall');
        $this->app->instance(RdpService::class, $service);

        $this->actingAs(User::factory()->create()->assignRole('Customer'));

        Livewire::test(RdpManager::class, ['server_id' => $server->server_id])
            ->call('openFirewall', $site->site_id)
            ->assertForbidden();
    }

    public function test_open_firewall_rejects_a_site_on_another_server(): void
    {
        $server = Server::factory()->create();
        $otherSite = Site::factory()->create();
        $service = $this->createMock(RdpService::class);
        $service->expects($this->never())->method('allowFirewall');
        $this->app->instance(RdpService::class, $service);

        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        $this->expectException(ModelNotFoundException::class);

        Livewire::test(RdpManager::class, ['server_id' => $server->server_id])
            ->call('openFirewall', $otherSite->site_id);
    }
}
