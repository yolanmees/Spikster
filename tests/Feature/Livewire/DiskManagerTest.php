<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\DiskManager;
use App\Models\Server;
use App\Models\User;
use App\Services\DaemonService;
use Livewire\Livewire;
use Tests\TestCase;

class DiskManagerTest extends TestCase
{
    private const DISK_JSON = '{"disks":[{"filesystem":"/dev/sda1","size_bytes":107374182400,"used_bytes":53687091200,"free_bytes":53687091200,"use_percent":50,"mount_point":"/"},{"filesystem":"/dev/sdb1","size_bytes":214748364800,"used_bytes":171798691840,"free_bytes":42949672960,"use_percent":95,"mount_point":"/mnt/backups"}],"total":2}';

    private function daemonReturning(string $output): DaemonService
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => $output]);

        return $daemon;
    }

    public function test_mount_loads_disks_from_the_daemon(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.disk-list')
            ->willReturn(['success' => true, 'output' => self::DISK_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DiskManager::class, ['server_id' => $server->server_id])
            ->assertSet('disks.0.mount_point', '/')
            ->assertSet('disks.1.use_percent', 95)
            ->assertSee('/mnt/backups')
            ->assertSee('100 GB')
            ->assertSee('95%');
    }

    public function test_refresh_reads_the_disks_again(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('send')
            ->with('server.disk-list')
            ->willReturn(['success' => true, 'output' => self::DISK_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DiskManager::class, ['server_id' => $server->server_id])
            ->call('refresh')
            ->assertSet('error', null)
            ->assertSet('loading', false);
    }

    public function test_daemon_failure_shows_an_error(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'output' => '', 'error' => 'daemon down']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DiskManager::class, ['server_id' => $server->server_id])
            ->assertSet('disks', [])
            ->assertSee('Could not read the disk list.');
    }

    public function test_invalid_daemon_output_shows_an_error(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning('not json'));

        Livewire::test(DiskManager::class, ['server_id' => $server->server_id])
            ->assertSet('disks', [])
            ->assertSee('Could not read the disk list.');
    }

    public function test_missing_server_shows_an_error(): void
    {
        Livewire::test(DiskManager::class, ['server_id' => 'missing-server'])
            ->assertSet('disks', [])
            ->assertSee('Server not found.');
    }

    public function test_disks_panel_is_shown_on_the_server_information_page(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning(self::DISK_JSON));

        $this->actingAs(User::factory()->create())
            ->get(route('server.edit.section', ['server_id' => $server->server_id, 'section' => 'information']))
            ->assertOk()
            ->assertSee('Disks and mounts');
    }
}
