<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiServerDisksTest extends TestCase
{
    private const DISK_JSON = '{"disks":[{"filesystem":"/dev/sda1","size_bytes":107374182400,"used_bytes":53687091200,"free_bytes":53687091200,"use_percent":50,"mount_point":"/"},{"filesystem":"/dev/sdb1","size_bytes":214748364800,"used_bytes":171798691840,"free_bytes":42949672960,"use_percent":95,"mount_point":"/mnt/backups"}],"total":2}';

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

    public function test_disk_list_returns_disks_from_the_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.disk-list')
            ->willReturn(['success' => true, 'output' => self::DISK_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson('/api/servers/'.$this->server->server_id.'/disks', $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('disks.0.filesystem', '/dev/sda1')
            ->assertJsonPath('disks.0.mount_point', '/')
            ->assertJsonPath('disks.0.size_bytes', 107374182400)
            ->assertJsonPath('disks.1.use_percent', 95)
            ->assertJsonPath('disks.1.mount_point', '/mnt/backups');
    }

    public function test_disk_list_handles_an_empty_disk_table(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => '{"disks":[],"total":0}']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson('/api/servers/'.$this->server->server_id.'/disks', $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total', 0)
            ->assertJsonPath('disks', []);
    }

    public function test_disk_list_uses_the_total_from_the_daemon_when_missing(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => '{"disks":[{"mount_point":"/"}]}']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson('/api/servers/'.$this->server->server_id.'/disks', $this->headers)
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('disks.0.mount_point', '/');
    }

    public function test_disk_list_reports_daemon_failure(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'output' => '', 'error' => 'daemon down']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson('/api/servers/'.$this->server->server_id.'/disks', $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);
    }

    public function test_disk_list_reports_invalid_daemon_output(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => 'not json']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson('/api/servers/'.$this->server->server_id.'/disks', $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);
    }

    public function test_disk_list_returns_not_found_for_an_unknown_server(): void
    {
        $this->getJson('/api/servers/server_missing/disks', $this->headers)
            ->assertNotFound();
    }

    public function test_user_without_monitoring_right_is_denied(): void
    {
        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->getJson('/api/servers/'.$this->server->server_id.'/disks', $headers)
            ->assertForbidden();
    }

    public function test_unauthenticated_user_is_denied(): void
    {
        $this->getJson('/api/servers/'.$this->server->server_id.'/disks')
            ->assertUnauthorized();
    }
}
