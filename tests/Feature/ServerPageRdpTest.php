<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ServerPageRdpTest extends TestCase
{
    public function test_server_information_page_shows_the_remote_desktop_card(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $server = Server::factory()->create();
        $user = User::factory()->create()->assignRole('Super Admin');

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => '']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs($user)
            ->get(route('server.edit.section', ['server_id' => $server->server_id, 'section' => 'information']))
            ->assertOk()
            ->assertSee('Remote Desktop')
            ->assertSee('Install RDP')
            ->assertSee('xrdp');
    }
}
