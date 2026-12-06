<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\SecurityUpdates;
use App\Models\Server;
use App\Models\User;
use App\Services\DaemonService;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityUpdatesTest extends TestCase
{
    private const UPDATES_JSON = '{"updates":[{"package":"openssl","version":"3.0.2-0ubuntu1.19","origin":"jammy-security","security":true},{"package":"curl","version":"7.81.0-1ubuntu1.16","origin":"jammy-updates","security":false}],"total":2,"security_count":1}';

    private function daemonReturning(string $output): DaemonService
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => $output]);

        return $daemon;
    }

    public function test_mount_loads_updates_from_the_daemon(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.security-updates')
            ->willReturn(['success' => true, 'output' => self::UPDATES_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SecurityUpdates::class, ['server_id' => $server->server_id])
            ->assertSet('updates.0.package', 'openssl')
            ->assertSet('securityCount', 1)
            ->assertSee('openssl')
            ->assertSee('jammy-security')
            ->assertSee('Security')
            ->assertSee('2 pending updates');
    }

    public function test_refresh_reads_the_updates_again(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('send')
            ->with('server.security-updates')
            ->willReturn(['success' => true, 'output' => self::UPDATES_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SecurityUpdates::class, ['server_id' => $server->server_id])
            ->call('refresh')
            ->assertSet('error', null)
            ->assertSet('loading', false);
    }

    public function test_no_updates_shows_an_empty_state(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning('{"updates":[],"total":0,"security_count":0}'));

        Livewire::test(SecurityUpdates::class, ['server_id' => $server->server_id])
            ->assertSet('updates', [])
            ->assertSee('No pending updates.');
    }

    public function test_daemon_failure_shows_an_error(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'output' => '', 'error' => 'daemon down']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SecurityUpdates::class, ['server_id' => $server->server_id])
            ->assertSet('updates', [])
            ->assertSee('Could not read the security updates.');
    }

    public function test_invalid_daemon_output_shows_an_error(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning('not json'));

        Livewire::test(SecurityUpdates::class, ['server_id' => $server->server_id])
            ->assertSet('updates', [])
            ->assertSee('Could not read the security updates.');
    }

    public function test_missing_server_shows_an_error(): void
    {
        Livewire::test(SecurityUpdates::class, ['server_id' => 'missing-server'])
            ->assertSet('updates', [])
            ->assertSee('Server not found.');
    }

    public function test_updates_panel_is_shown_on_the_server_information_page(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning(self::UPDATES_JSON));

        $this->actingAs(User::factory()->create())
            ->get(route('server.edit.section', ['server_id' => $server->server_id, 'section' => 'information']))
            ->assertOk()
            ->assertSee('Security updates');
    }
}
