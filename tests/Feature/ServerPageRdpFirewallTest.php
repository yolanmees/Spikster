<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ServerPageRdpFirewallTest extends TestCase
{
    public function test_server_information_page_shows_the_firewall_action_for_a_site(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $server = Server::factory()->create();
        $site = Site::factory()->forServer($server)->create(['domain' => 'rdp-site.example.com']);
        $user = User::factory()->create()->assignRole('Super Admin');

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => '']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs($user)
            ->get(route('server.edit.section', ['server_id' => $server->server_id, 'section' => 'information']))
            ->assertOk()
            ->assertSee('Firewall port 3389')
            ->assertSee('Open port 3389')
            ->assertSee($site->site_id);
    }
}
