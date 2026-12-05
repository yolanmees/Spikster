<?php

namespace Tests\Unit;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\BackupTransferService;
use App\Services\RemoteDaemonService;
use App\Services\RestoreToOtherServerService;
use Database\Seeders\RolesAndPermissionsSeeder;

class RestoreToOtherServerServiceTest extends UnitTestCase
{
    /** @var array<int, array{action: string, params: array<string, string>}> */
    private array $sent = [];

    /** @var array<int, string> */
    private array $uploads = [];

    /** @var array<int, string> */
    private array $deletes = [];

    private string $remoteOutput = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->sent = [];
        $this->uploads = [];
        $this->deletes = [];
        $this->fakeTransfer();
        $this->fakeRemote(fn (string $action): array => ['success' => true, 'output' => $action === 'backup.checksum' ? $this->remoteOutput : '']);
    }

    public function test_uploads_the_archive_and_restores_it_on_the_target_server(): void
    {
        $server = Server::factory()->create();
        $targetServer = Server::factory()->create(['name' => 'target server']);
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($targetServer)->create();
        $backup = $this->makeBackup($source);

        $queued = $this->service()->restore($backup, $target, true, true, '', $this->admin());

        $this->assertTrue($queued);
        $this->assertCount(1, $this->uploads);
        $this->assertSame($backup->filepath, $this->uploads[0][0]);
        $this->assertSame('backup.checksum', $this->sent[0]['action']);
        $this->assertSame('backup.restore', $this->sent[1]['action']);
        $this->assertSame($target->username, $this->sent[1]['params']['username']);
        $this->assertSame($target->username, $this->sent[1]['params']['db_name']);
        $this->assertSame('/home/'.$target->username.'/web', $this->sent[1]['params']['site_root']);
        $this->assertSame('true', $this->sent[1]['params']['restore_files']);
        $this->assertSame('true', $this->sent[1]['params']['restore_database']);
        $this->assertCount(1, $this->deletes);
    }

    public function test_rejects_a_target_on_the_source_server(): void
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($server)->create();

        $queued = $this->service()->restore($this->makeBackup($source), $target, true, true, '', $this->admin());

        $this->assertFalse($queued);
        $this->assertSame([], $this->uploads);
        $this->assertSame([], $this->sent);
    }

    public function test_rejects_panel_and_source_sites(): void
    {
        $server = Server::factory()->create();
        $other = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $panel = Site::factory()->forServer($other)->panel()->create();

        $service = $this->service();
        $backup = $this->makeBackup($source);

        $this->assertFalse($service->restore($backup, $source, true, true, '', $this->admin()));
        $this->assertFalse($service->restore($backup, $panel, true, true, '', $this->admin()));
        $this->assertSame([], $this->uploads);
    }

    public function test_rejects_an_empty_selection_and_a_missing_backup_part(): void
    {
        $server = Server::factory()->create();
        $targetServer = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($targetServer)->create();
        $backup = $this->makeBackup($source, ['includes_database' => false]);
        $service = $this->service();

        $this->assertFalse($service->restore($backup, $target, false, false, '', $this->admin()));
        $this->assertFalse($service->restore($backup, $target, true, true, '', $this->admin()));
        $this->assertSame([], $this->uploads);
    }

    public function test_rejects_a_user_without_backup_access(): void
    {
        $server = Server::factory()->create();
        $targetServer = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($targetServer)->create();

        $queued = $this->service()->restore($this->makeBackup($source), $target, true, true, '', User::factory()->create());

        $this->assertFalse($queued);
        $this->assertSame([], $this->uploads);
    }

    public function test_rejects_a_local_checksum_mismatch(): void
    {
        $server = Server::factory()->create();
        $targetServer = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($targetServer)->create();
        $backup = $this->makeBackup($source, ['checksum' => 'not-the-file-hash']);

        $queued = $this->service()->restore($backup, $target, true, true, '', $this->admin());

        $this->assertFalse($queued);
        $this->assertSame([], $this->uploads);
    }

    public function test_rejects_a_remote_checksum_mismatch_and_cleans_up(): void
    {
        $server = Server::factory()->create();
        $targetServer = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($targetServer)->create();
        $backup = $this->makeBackup($source);
        $this->fakeRemote(['success' => true, 'output' => 'different hash']);

        $queued = $this->service()->restore($backup, $target, true, true, '', $this->admin());

        $this->assertFalse($queued);
        $this->assertCount(1, $this->sent);
        $this->assertCount(1, $this->deletes);
    }

    public function test_decrypts_an_encrypted_backup_on_the_target_server(): void
    {
        $decrypted = '/tmp/spikster-restore-11111111-1111-1111-1111-111111111111.decrypted.tar.gz';
        $server = Server::factory()->create();
        $targetServer = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($targetServer)->create();
        $backup = $this->makeBackup($source, ['is_encrypted' => true]);
        $this->fakeRemote(function (string $action) use ($decrypted, $backup): array {
            return match ($action) {
                'backup.checksum' => ['success' => true, 'output' => (string) $backup->checksum],
                'backup.decrypt' => ['success' => true, 'output' => $decrypted],
                default => ['success' => true, 'output' => ''],
            };
        });

        $queued = $this->service()->restore($backup, $target, true, true, 'secret password', $this->admin());

        $this->assertTrue($queued);
        $this->assertSame('backup.decrypt', $this->sent[1]['action']);
        $this->assertSame($decrypted, $this->sent[2]['params']['archive']);
        $this->assertCount(2, $this->deletes);
    }

    public function test_needs_a_password_for_an_encrypted_backup(): void
    {
        $server = Server::factory()->create();
        $targetServer = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($targetServer)->create();
        $backup = $this->makeBackup($source, ['is_encrypted' => true]);

        $queued = $this->service()->restore($backup, $target, true, true, '', $this->admin());

        $this->assertFalse($queued);
        $this->assertSame([], $this->uploads);
    }

    public function test_lists_only_sites_on_other_servers(): void
    {
        $server = Server::factory()->create();
        $targetServer = Server::factory()->create(['name' => 'other server']);
        $source = Site::factory()->forServer($server)->create(['domain' => 'source.test']);
        Site::factory()->forServer($server)->create(['domain' => 'same-server.test']);
        $target = Site::factory()->forServer($targetServer)->create(['domain' => 'target.test']);
        Site::factory()->forServer($targetServer)->panel()->create(['domain' => 'panel.test']);

        $targets = $this->service()->targets($this->admin(), $source);

        $this->assertSame([[
            'site_id' => (string) $target->site_id,
            'domain' => 'target.test',
            'server_name' => 'other server',
        ]], $targets);
    }

    private function service(): RestoreToOtherServerService
    {
        return app(RestoreToOtherServerService::class);
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('Super Admin');
    }

    private function fakeTransfer(): void
    {
        $transfer = $this->getMockBuilder(BackupTransferService::class)
            ->onlyMethods(['upload', 'delete'])
            ->getMock();
        $transfer->method('upload')->willReturnCallback(
            function (mixed $server, string $local, string $remote): bool {
                $this->uploads[] = [$local, $remote];

                return true;
            }
        );
        $transfer->method('delete')->willReturnCallback(function (mixed $server, string $path): void {
            $this->deletes[] = $path;
        });
        $this->app->instance(BackupTransferService::class, $transfer);
    }

    /** @param array<string, string>|callable(string): array<string, mixed> $result */
    private function fakeRemote(array|callable $result): void
    {
        $remote = $this->createMock(RemoteDaemonService::class);
        $remote->method('send')->willReturnCallback(
            function (mixed $server, string $action, array $params = []) use ($result): array {
                $this->sent[] = ['action' => $action, 'params' => $params];

                return is_callable($result) ? $result($action) : $result;
            }
        );
        $this->app->instance(RemoteDaemonService::class, $remote);
    }

    /** @param array<string, mixed> $overrides */
    private function makeBackup(Site $site, array $overrides = []): Backup
    {
        $path = tempnam(sys_get_temp_dir(), 'spikster-other-server-').'.tar.gz';
        file_put_contents($path, 'backup contents');
        $this->remoteOutput = (string) hash_file('sha256', $path);

        return Backup::create(array_merge([
            'site_id' => $site->site_id,
            'server_id' => $site->server->server_id,
            'type' => 'full',
            'filename' => 'backup.tar.gz',
            'filepath' => $path,
            'status' => 'completed',
            'storage_location' => 'local',
            'includes_database' => true,
            'includes_files' => true,
            'is_encrypted' => false,
            'checksum' => hash_file('sha256', $path),
        ], $overrides));
    }
}
