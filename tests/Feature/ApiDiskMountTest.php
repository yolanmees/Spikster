<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ApiDiskMountTest extends TestCase
{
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

    private function editMount(array $overrides = []): TestResponse
    {
        return $this->patchJson(
            '/api/servers/'.$this->server->server_id.'/disks/mounts',
            array_merge([
                'mount_point' => '/mnt/backups',
                'device' => '/dev/sdb1',
                'fs_type' => 'ext4',
                'options' => 'defaults,noatime',
            ], $overrides),
            $this->headers
        );
    }

    private function createPartition(array $overrides = []): TestResponse
    {
        return $this->postJson(
            '/api/servers/'.$this->server->server_id.'/disks/partitions',
            array_merge([
                'device' => '/dev/sdb',
                'start' => '1M',
                'size' => '10G',
                'confirm' => true,
            ], $overrides),
            $this->headers
        );
    }

    private function applyMount(array $overrides = []): TestResponse
    {
        return $this->postJson(
            '/api/servers/'.$this->server->server_id.'/disks/mounts/apply',
            array_merge(['mount_point' => '/mnt/backups'], $overrides),
            $this->headers
        );
    }

    private function removeMount(array $overrides = []): TestResponse
    {
        return $this->postJson(
            '/api/servers/'.$this->server->server_id.'/disks/mounts/remove',
            array_merge(['mount_point' => '/mnt/backups'], $overrides),
            $this->headers
        );
    }

    private function restoreBackup(): TestResponse
    {
        return $this->postJson(
            '/api/servers/'.$this->server->server_id.'/disks/mounts/backup-restore',
            [],
            $this->headers
        );
    }

    public function test_edit_mount_sends_checked_values_to_the_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.mount-edit', [
                'device' => '/dev/sdb1',
                'mount_point' => '/mnt/backups',
                'fs_type' => 'ext4',
                'options' => 'defaults,noatime',
            ])
            ->willReturn(['success' => true, 'output' => 'mount entry updated']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->editMount()
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mount_point', '/mnt/backups')
            ->assertJsonPath('device', '/dev/sdb1');
    }

    public function test_edit_mount_uses_defaults_for_empty_options(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.mount-edit', $this->callback(fn (array $params): bool => $params['options'] === 'defaults'))
            ->willReturn(['success' => true]);
        $this->app->instance(DaemonService::class, $daemon);

        $this->editMount(['options' => '   '])->assertOk();
    }

    public function test_edit_mount_rejects_an_unsafe_mount_point(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->editMount(['mount_point' => '/etc/../shadow'])->assertStatus(422);
    }

    public function test_edit_mount_rejects_an_unsafe_device(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->editMount(['device' => '/dev/sdb1; reboot'])->assertStatus(422);
    }

    public function test_edit_mount_rejects_an_unknown_file_system(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->editMount(['fs_type' => 'ntfs'])->assertStatus(422);
    }

    public function test_edit_mount_rejects_an_unknown_option(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->editMount(['options' => 'defaults,suid'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_edit_mount_reports_a_daemon_error(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'error' => 'mount entry not found: /mnt/backups']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->editMount()
            ->assertStatus(422)
            ->assertJsonPath('message', 'mount entry not found: /mnt/backups');
    }

    public function test_edit_mount_reports_a_daemon_exception(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willThrowException(new \Exception('daemon down'));
        $this->app->instance(DaemonService::class, $daemon);

        $this->editMount()
            ->assertStatus(500)
            ->assertJsonPath('success', false);
    }

    public function test_create_partition_sends_checked_values_to_the_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.partition-create', [
                'device' => '/dev/sdb',
                'start' => '1M',
                'size' => '10G',
                'confirm' => 'yes',
            ])
            ->willReturn(['success' => true, 'output' => 'partition created']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->createPartition()
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('device', '/dev/sdb');
    }

    public function test_create_partition_rejects_a_missing_confirm(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->createPartition(['confirm' => false])->assertStatus(422);
    }

    public function test_create_partition_rejects_a_partition_device(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->createPartition(['device' => '/dev/sdb1'])->assertStatus(422);
    }

    public function test_create_partition_rejects_an_unsafe_size(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->createPartition(['size' => '10G; dd if=/dev/zero'])->assertStatus(422);
    }

    public function test_create_partition_reports_a_daemon_error(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'error' => 'disk has a mounted partition: /dev/sdb']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->createPartition()
            ->assertStatus(422)
            ->assertJsonPath('message', 'disk has a mounted partition: /dev/sdb');
    }

    public function test_apply_mount_sends_the_checked_mount_point_to_the_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.mount-apply', ['mount_point' => '/mnt/backups'])
            ->willReturn(['success' => true, 'output' => 'mount applied']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->applyMount()
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mount_point', '/mnt/backups');
    }

    public function test_apply_mount_rejects_an_unsafe_mount_point(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->applyMount(['mount_point' => '/etc/shadow'])->assertStatus(422);
    }

    public function test_apply_mount_rejects_dot_folders(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->applyMount(['mount_point' => '/mnt/../etc'])->assertStatus(422);
    }

    public function test_apply_mount_reports_a_daemon_error(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'error' => 'mount entry not found: /mnt/backups']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->applyMount()
            ->assertStatus(422)
            ->assertJsonPath('message', 'mount entry not found: /mnt/backups');
    }

    public function test_apply_mount_reports_a_daemon_exception(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willThrowException(new \Exception('daemon down'));
        $this->app->instance(DaemonService::class, $daemon);

        $this->applyMount()
            ->assertStatus(500)
            ->assertJsonPath('success', false);
    }

    public function test_remove_mount_sends_the_checked_mount_point_to_the_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.mount-remove', ['mount_point' => '/srv/data'])
            ->willReturn(['success' => true, 'output' => 'mount entry removed']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->removeMount(['mount_point' => '/srv/data'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mount_point', '/srv/data');
    }

    public function test_remove_mount_rejects_an_unsafe_mount_point(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->removeMount(['mount_point' => '/etc/shadow'])->assertStatus(422);
    }

    public function test_remove_mount_rejects_dot_folders(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->removeMount(['mount_point' => '/media/../etc'])->assertStatus(422);
    }

    public function test_remove_mount_reports_a_daemon_error(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'error' => 'mount point is busy: /mnt/backups']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->removeMount()
            ->assertStatus(422)
            ->assertJsonPath('message', 'mount point is busy: /mnt/backups');
    }

    public function test_remove_mount_reports_a_daemon_exception(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willThrowException(new \Exception('daemon down'));
        $this->app->instance(DaemonService::class, $daemon);

        $this->removeMount()
            ->assertStatus(500)
            ->assertJsonPath('success', false);
    }

    public function test_backup_restore_calls_the_daemon_without_parameters(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('server.mount-backup-restore')
            ->willReturn(['success' => true, 'output' => 'fstab backup restored']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->restoreBackup()
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'The previous fstab was restored.');
    }

    public function test_backup_restore_reports_a_daemon_error(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'error' => 'no fstab backup found']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->restoreBackup()
            ->assertStatus(422)
            ->assertJsonPath('message', 'no fstab backup found');
    }

    public function test_backup_restore_reports_a_daemon_exception(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willThrowException(new \Exception('daemon down'));
        $this->app->instance(DaemonService::class, $daemon);

        $this->restoreBackup()
            ->assertStatus(500)
            ->assertJsonPath('success', false);
    }

    public function test_unknown_server_is_not_found(): void
    {
        $this->patchJson('/api/servers/server_missing/disks/mounts', [
            'mount_point' => '/mnt/backups',
            'device' => '/dev/sdb1',
            'fs_type' => 'ext4',
            'options' => 'defaults',
        ], $this->headers)->assertNotFound();

        $this->postJson('/api/servers/server_missing/disks/partitions', [
            'device' => '/dev/sdb',
            'start' => '1M',
            'size' => '10G',
            'confirm' => true,
        ], $this->headers)->assertNotFound();

        $this->postJson('/api/servers/server_missing/disks/mounts/apply', ['mount_point' => '/mnt/backups'], $this->headers)->assertNotFound();
        $this->postJson('/api/servers/server_missing/disks/mounts/remove', ['mount_point' => '/mnt/backups'], $this->headers)->assertNotFound();
        $this->postJson('/api/servers/server_missing/disks/mounts/backup-restore', [], $this->headers)->assertNotFound();
    }

    public function test_user_without_server_configure_right_is_denied(): void
    {
        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->patchJson('/api/servers/'.$this->server->server_id.'/disks/mounts', [], $headers)
            ->assertForbidden();
        $this->postJson('/api/servers/'.$this->server->server_id.'/disks/partitions', [], $headers)
            ->assertForbidden();
        $this->postJson('/api/servers/'.$this->server->server_id.'/disks/mounts/apply', [], $headers)
            ->assertForbidden();
        $this->postJson('/api/servers/'.$this->server->server_id.'/disks/mounts/remove', [], $headers)
            ->assertForbidden();
        $this->postJson('/api/servers/'.$this->server->server_id.'/disks/mounts/backup-restore', [], $headers)
            ->assertForbidden();
    }

    public function test_unauthenticated_user_is_denied(): void
    {
        $this->patchJson('/api/servers/'.$this->server->server_id.'/disks/mounts', [])
            ->assertUnauthorized();
        $this->postJson('/api/servers/'.$this->server->server_id.'/disks/partitions', [])
            ->assertUnauthorized();
        $this->postJson('/api/servers/'.$this->server->server_id.'/disks/mounts/apply', [])
            ->assertUnauthorized();
        $this->postJson('/api/servers/'.$this->server->server_id.'/disks/mounts/remove', [])
            ->assertUnauthorized();
        $this->postJson('/api/servers/'.$this->server->server_id.'/disks/mounts/backup-restore', [])
            ->assertUnauthorized();
    }
}
