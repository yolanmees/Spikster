<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\MountManager;
use App\Models\Server;
use App\Services\DaemonService;
use Livewire\Livewire;
use Tests\TestCase;

class MountManagerTest extends TestCase
{
    private const MOUNT_JSON = '{"mounts":[{"device":"/dev/sdb1","mount_point":"/mnt/backup","fs_type":"ext4","options":"defaults"}],"total":1}';

    private function daemonReturning(string $output): DaemonService
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => $output]);

        return $daemon;
    }

    public function test_mount_loads_entries_from_the_daemon(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.mount-list')
            ->willReturn(['success' => true, 'output' => self::MOUNT_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MountManager::class, ['server_id' => $server->server_id])
            ->assertSet('mounts.0.mount_point', '/mnt/backup')
            ->assertSee('/dev/sdb1')
            ->assertSee('ext4');
    }

    public function test_add_mount_sends_checked_values_and_refreshes(): void
    {
        $server = Server::factory()->create();
        $sent = [];
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(function (string $action, array $params = []) use (&$sent) {
            $sent[] = [$action, $params];

            return $action === 'server.mount-add'
                ? ['success' => true, 'output' => 'mount entry added']
                : ['success' => true, 'output' => self::MOUNT_JSON];
        });
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MountManager::class, ['server_id' => $server->server_id])
            ->set('device', '/dev/sdc1')
            ->set('mountPoint', '/srv/data')
            ->set('fsType', 'xfs')
            ->set('options', 'rw,noatime')
            ->call('addMount')
            ->assertSet('message', 'Mount entry added. It will be used on the next boot.')
            ->assertSet('device', '')
            ->assertSet('error', null);

        $this->assertSame('server.mount-add', $sent[1][0]);
        $this->assertSame([
            'device' => '/dev/sdc1',
            'mount_point' => '/srv/data',
            'fs_type' => 'xfs',
            'options' => 'rw,noatime',
        ], $sent[1][1]);
        $this->assertSame('server.mount-list', $sent[2][0]);
    }

    public function test_unsafe_device_is_rejected_before_calling_the_daemon(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.mount-list')
            ->willReturn(['success' => true, 'output' => self::MOUNT_JSON]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MountManager::class, ['server_id' => $server->server_id])
            ->set('device', '/dev/sda; reboot')
            ->set('mountPoint', '/mnt/data')
            ->call('addMount')
            ->assertSet('error', 'Use a device such as /dev/sdb1, UUID or LABEL.');
    }

    public function test_system_mount_point_is_rejected(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning(self::MOUNT_JSON));

        Livewire::test(MountManager::class, ['server_id' => $server->server_id])
            ->set('device', '/dev/sdb1')
            ->set('mountPoint', '/etc')
            ->call('addMount')
            ->assertSet('error', 'Use a mount point under /mnt, /srv or /media.');
    }

    public function test_parent_path_in_mount_point_is_rejected(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning(self::MOUNT_JSON));

        Livewire::test(MountManager::class, ['server_id' => $server->server_id])
            ->set('device', '/dev/sdb1')
            ->set('mountPoint', '/mnt/../etc')
            ->call('addMount')
            ->assertSet('error', 'Use a mount point under /mnt, /srv or /media.');
    }

    public function test_unknown_file_system_is_rejected(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning(self::MOUNT_JSON));

        Livewire::test(MountManager::class, ['server_id' => $server->server_id])
            ->set('device', '/dev/sdb1')
            ->set('mountPoint', '/mnt/data')
            ->set('fsType', 'evil')
            ->call('addMount')
            ->assertSet('error', 'Choose a supported file system.');
    }

    public function test_daemon_error_is_shown(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(function (string $action, array $params = []) {
            return $action === 'server.mount-add'
                ? ['success' => false, 'output' => '', 'error' => 'mount point is already in use: /mnt/data']
                : ['success' => true, 'output' => self::MOUNT_JSON];
        });
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MountManager::class, ['server_id' => $server->server_id])
            ->set('device', '/dev/sdb1')
            ->set('mountPoint', '/mnt/data')
            ->call('addMount')
            ->assertSet('message', null)
            ->assertSee('mount point is already in use: /mnt/data');
    }

    public function test_invalid_daemon_output_shows_an_error(): void
    {
        $server = Server::factory()->create();
        $this->app->instance(DaemonService::class, $this->daemonReturning('not json'));

        Livewire::test(MountManager::class, ['server_id' => $server->server_id])
            ->assertSet('mounts', [])
            ->assertSee('Could not read the mount entries.');
    }

    public function test_missing_server_shows_an_error(): void
    {
        Livewire::test(MountManager::class, ['server_id' => 'missing-server'])
            ->assertSet('mounts', [])
            ->assertSee('Server not found.');
    }
}
