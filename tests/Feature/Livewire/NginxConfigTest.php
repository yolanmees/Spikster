<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\NginxConfig;
use App\Models\Server;
use App\Models\User;
use App\Services\DaemonService;
use Livewire\Livewire;
use Tests\TestCase;

class NginxConfigTest extends TestCase
{
    private const TEST_OUTPUT = 'nginx: configuration file /etc/nginx/nginx.conf test is successful';

    public function test_test_shows_the_nginx_output(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.nginx.test')
            ->willReturn(['success' => true, 'output' => self::TEST_OUTPUT]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxConfig::class, ['server_id' => $server->server_id])
            ->call('test')
            ->assertSet('output', self::TEST_OUTPUT)
            ->assertSet('error', null)
            ->assertSee(self::TEST_OUTPUT);
    }

    public function test_test_shows_an_error_when_the_daemon_reports_a_bad_config(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.nginx.test')
            ->willReturn(['success' => false, 'output' => 'unknown directive', 'error' => 'test failed']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxConfig::class, ['server_id' => $server->server_id])
            ->call('test')
            ->assertSet('output', null)
            ->assertSee('Nginx config test failed');
    }

    public function test_test_handles_a_daemon_exception(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willThrowException(new \Exception('daemon down'));
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxConfig::class, ['server_id' => $server->server_id])
            ->call('test')
            ->assertSee('Could not test the nginx config')
            ->assertSet('busy', false);
    }

    public function test_reload_tests_the_config_before_it_reloads_nginx(): void
    {
        $server = Server::factory()->create();
        $calls = [];
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('send')
            ->willReturnCallback(function (string $action, array $params = []) use (&$calls): array {
                $calls[] = $action;

                return $action === 'server.nginx.test'
                    ? ['success' => true, 'output' => self::TEST_OUTPUT]
                    : ['success' => true, 'output' => 'nginx reloaded'];
            });
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxConfig::class, ['server_id' => $server->server_id])
            ->call('reload')
            ->assertSet('message', 'Nginx config reloaded.')
            ->assertSee('Nginx config reloaded.');

        $this->assertSame(['server.nginx.test', 'reload'], $calls);
    }

    public function test_reload_is_blocked_when_the_config_test_fails(): void
    {
        $server = Server::factory()->create();
        $calls = [];
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->willReturnCallback(function (string $action, array $params = []) use (&$calls): array {
                $calls[] = $action;

                return ['success' => false, 'output' => '', 'error' => 'test failed'];
            });
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxConfig::class, ['server_id' => $server->server_id])
            ->call('reload')
            ->assertSet('message', 'Fix the nginx config before you reload.')
            ->assertSet('messageType', 'error');

        $this->assertSame(['server.nginx.test'], $calls);
    }

    public function test_unknown_server_does_not_call_the_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxConfig::class, ['server_id' => 'srv_missing'])
            ->call('test')
            ->assertSet('error', 'Server not found.');
    }

    public function test_card_is_shown_on_the_server_tools_page(): void
    {
        $server = Server::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('server.edit.section', ['server_id' => $server->server_id, 'section' => 'tools']))
            ->assertOk()
            ->assertSee('Nginx Config')
            ->assertSee('Test config');
    }
}
