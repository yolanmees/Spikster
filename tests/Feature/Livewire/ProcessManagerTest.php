<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\ProcessManager;
use App\Models\Server;
use App\Models\User;
use App\Services\DaemonService;
use Livewire\Livewire;
use Tests\TestCase;

class ProcessManagerTest extends TestCase
{
    private const PROCESS_JSON = '{"processes":[{"pid":1234,"user":"webuser","cpu_percent":9.5,"memory_percent":2.4,"time":"1:23","command":"php-fpm: pool webuser"}],"total":1}';

    private function daemonReturning(string $output): DaemonService
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => $output]);

        return $daemon;
    }

    public function test_mount_loads_processes(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning(self::PROCESS_JSON));

        Livewire::test(ProcessManager::class, ['server_id' => $server->server_id])
            ->assertSet('processes.0.pid', 1234)
            ->assertSee('php-fpm: pool webuser')
            ->assertSee('1 processes shown.');
    }

    public function test_refresh_uses_the_selected_sort_and_direction(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('send')
            ->with('server.process-list', $this->callback(fn (array $params): bool => in_array($params, [
                ['sort' => 'cpu', 'desc' => 'true'],
                ['sort' => 'pid', 'desc' => 'false'],
            ], true)))
            ->willReturn(['success' => true, 'output' => self::PROCESS_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ProcessManager::class, ['server_id' => $server->server_id])
            ->set('sort', 'pid')
            ->set('direction', 'asc')
            ->call('refresh')
            ->assertSet('direction', 'asc');
    }

    public function test_daemon_failure_shows_an_error(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'output' => '', 'error' => 'daemon down']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ProcessManager::class, ['server_id' => $server->server_id])
            ->assertSet('processes', [])
            ->assertSee('Could not read the process list.');
    }

    public function test_kill_sends_term_for_a_listed_process(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(3))
            ->method('send')
            ->willReturnCallback(function (string $action, array $params): array {
                if ($action === 'server.process-kill') {
                    $this->assertSame(['pid' => '1234', 'signal' => 'TERM'], $params);

                    return ['success' => true, 'output' => 'process signaled'];
                }

                return ['success' => true, 'output' => self::PROCESS_JSON];
            });
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ProcessManager::class, ['server_id' => $server->server_id])
            ->call('confirmKill', 1234)
            ->assertSet('confirmPid', 1234)
            ->call('kill', 'TERM')
            ->assertSet('confirmPid', null)
            ->assertSee('Sent TERM to process 1234.');
    }

    public function test_kill_refuses_a_pid_not_in_the_list(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ProcessManager::class, ['server_id' => $server->server_id])
            ->set('processes', [])
            ->call('confirmKill', 9999)
            ->assertSet('confirmPid', null);
    }

    public function test_kill_refuses_an_unknown_signal(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ProcessManager::class, ['server_id' => $server->server_id])
            ->call('confirmKill', 1234)
            ->call('kill', 'STOP')
            ->assertSet('confirmPid', null);
    }

    public function test_processes_panel_is_shown_on_the_server_information_page(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning(self::PROCESS_JSON));

        $this->actingAs(User::factory()->create())
            ->get(route('server.edit.section', ['server_id' => $server->server_id, 'section' => 'information']))
            ->assertOk()
            ->assertSee('Running Processes');
    }
}
