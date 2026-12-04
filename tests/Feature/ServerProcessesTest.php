<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ServerProcessesTest extends TestCase
{
    private const PROCESS_JSON = '{"processes":[{"pid":1234,"user":"webuser","cpu_percent":9.5,"memory_percent":2.4,"time":"1:23","command":"php-fpm: pool webuser"}],"total":1}';

    private User $user;

    private Server $server;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->create()->assignRole('Super Admin');
        $this->server = Server::factory()->create();
        $this->headers = ['Authorization' => 'Bearer '.$this->user->createToken('test')->plainTextToken];
    }

    public function test_process_list_returns_sorted_processes(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.process-list', ['sort' => 'memory', 'desc' => 'true'])
            ->willReturn(['success' => true, 'output' => self::PROCESS_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson('/api/servers/'.$this->server->server_id.'/processes?sort=memory', $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('sort', 'memory')
            ->assertJsonPath('direction', 'desc')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('processes.0.pid', 1234)
            ->assertJsonPath('processes.0.command', 'php-fpm: pool webuser');
    }

    public function test_process_list_accepts_ascending_direction(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.process-list', ['sort' => 'pid', 'desc' => 'false'])
            ->willReturn(['success' => true, 'output' => self::PROCESS_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson('/api/servers/'.$this->server->server_id.'/processes?sort=pid&direction=asc', $this->headers)
            ->assertOk()
            ->assertJsonPath('direction', 'asc');
    }

    public function test_process_list_rejects_unknown_sort_field(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.process-list', ['sort' => 'cpu', 'desc' => 'true'])
            ->willReturn(['success' => true, 'output' => self::PROCESS_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson('/api/servers/'.$this->server->server_id.'/processes?sort=command%3B%20rm', $this->headers)
            ->assertOk()
            ->assertJsonPath('sort', 'cpu');
    }

    public function test_process_list_reports_daemon_failure(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'output' => '', 'error' => 'daemon down']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson('/api/servers/'.$this->server->server_id.'/processes', $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);
    }

    public function test_kill_sends_the_signal_to_the_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.process-kill', ['pid' => '1234', 'signal' => 'TERM'])
            ->willReturn(['success' => true, 'output' => 'process signaled']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson('/api/servers/'.$this->server->server_id.'/processes/kill', ['pid' => 1234], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('pid', 1234)
            ->assertJsonPath('signal', 'TERM');
    }

    public function test_kill_rejects_invalid_pid_without_calling_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson('/api/servers/'.$this->server->server_id.'/processes/kill', ['pid' => '-1'], $this->headers)
            ->assertStatus(422);
        $this->postJson('/api/servers/'.$this->server->server_id.'/processes/kill', ['pid' => '1; rm -rf /'], $this->headers)
            ->assertStatus(422);
    }

    public function test_kill_rejects_unknown_signal_without_calling_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson('/api/servers/'.$this->server->server_id.'/processes/kill', [
            'pid' => 1234,
            'signal' => 'STOP',
        ], $this->headers)->assertStatus(422);
    }

    public function test_kill_reports_daemon_failure(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'output' => '', 'error' => 'no such process']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson('/api/servers/'.$this->server->server_id.'/processes/kill', [
            'pid' => 999999,
            'signal' => 'KILL',
        ], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);
    }

    public function test_unauthenticated_requests_are_denied(): void
    {
        $this->getJson('/api/servers/'.$this->server->server_id.'/processes')->assertStatus(401);
        $this->postJson('/api/servers/'.$this->server->server_id.'/processes/kill', ['pid' => 1234])->assertStatus(401);
    }

    public function test_unknown_server_returns_not_found(): void
    {
        $this->getJson('/api/servers/srv_missing/processes', $this->headers)->assertNotFound();
        $this->postJson('/api/servers/srv_missing/processes/kill', ['pid' => 1234], $this->headers)->assertNotFound();
    }
}
