<?php

namespace Tests\Unit;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\BackupTransferService;
use App\Services\RemoteBackupTransferService;
use App\Services\RemoteDaemonService;
use App\Services\RestoreFromRemoteServerService;
use Database\Seeders\RolesAndPermissionsSeeder;

class RestoreFromRemoteServerServiceTest extends UnitTestCase
{
    /** @var array<int, array{source: string, source_path: string, target: string, target_path: string}> */
    private array $copies = [];

    /** @var array<int, array<string, string>> */
    private array $sent = [];

    /** @var array<int, string> */
    private array $deletes = [];

    private string $remoteOutput = '';

    private bool $copyWorks = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->copies = [];
        $this->sent = [];
        $this->deletes = [];
        $this->copyWorks = true;
        $this->fakeCopy();
        $this->fakeRemote();
    }

    public function test_copies_the_archive_and_restores_it_on_the_third_server(): void
    {
        [$source, $target, $backup] = $this->pair();

        $queued = $this->service()->restore($backup, $target, true, true, '', $this->admin());

        $this->assertTrue($queued);
        $this->assertCount(1, $this->copies);
        $this->assertSame($backup->filepath, $this->copies[0]['source_path']);
        $this->assertSame($target->username, $this->sent[1]['params']['username']);
        $this->assertSame($target->username, $this->sent[1]['params']['db_name']);
        $this->assertSame('/home/'.$target->username.'/web', $this->sent[1]['params']['site_root']);
        $this->assertSame('true', $this->sent[1]['params']['restore_files']);
        $this->assertSame('true', $this->sent[1]['params']['restore_database']);
        $this->assertContains('backup.checksum', array_column($this->sent, 'action'));
    }

    public function test_rejects_a_target_on_the_source_server(): void
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($server)->create();

        $queued = $this->service()->restore($this->makeBackup($source), $target, true, true, '', $this->admin());

        $this->assertFalse($queued);
        $this->assertSame([], $this->copies);
    }

    public function test_rejects_panel_sites_and_the_source_site(): void
    {
        $source = Site::factory()->forServer(Server::factory()->create())->create();
        $panel = Site::factory()->forServer(Server::factory()->create())->panel()->create();
        $backup = $this->makeBackup($source);
        $service = $this->service();

        $this->assertFalse($service->restore($backup, $source, true, true, '', $this->admin()));
        $this->assertFalse($service->restore($backup, $panel, true, true, '', $this->admin()));
        $this->assertSame([], $this->copies);
    }

    public function test_rejects_an_empty_selection_and_a_missing_backup_part(): void
    {
        [$source, $target] = $this->pair();
        $backup = $this->makeBackup($source, ['includes_database' => false]);
        $service = $this->service();

        $this->assertFalse($service->restore($backup, $target, false, false, '', $this->admin()));
        $this->assertFalse($service->restore($backup, $target, true, true, '', $this->admin()));
        $this->assertSame([], $this->copies);
    }

    public function test_rejects_a_user_without_backup_access(): void
    {
        [, $target, $backup] = $this->pair();

        $queued = $this->service()->restore($backup, $target, true, true, '', User::factory()->create());

        $this->assertFalse($queued);
        $this->assertSame([], $this->copies);
    }

    public function test_rejects_a_backup_outside_the_managed_backup_directory(): void
    {
        [$source, $target] = $this->pair();
        $backup = $this->makeBackup($source, ['filepath' => '/tmp/other.tar.gz']);

        $this->assertFalse($this->service()->restore($backup, $target, true, true, '', $this->admin()));
        $this->assertSame([], $this->copies);
    }

    public function test_rejects_a_failed_copy(): void
    {
        [$source, $target, $backup] = $this->pair();
        $this->copyWorks = false;

        $this->assertFalse($this->service()->restore($backup, $target, true, true, '', $this->admin()));
        $this->assertSame([], $this->sent);
    }

    public function test_rejects_a_remote_checksum_mismatch(): void
    {
        [$source, $target, $backup] = $this->pair();
        $this->remoteOutput = 'different hash';

        $this->assertFalse($this->service()->restore($backup, $target, true, true, '', $this->admin()));
        $this->assertCount(1, $this->deletes);
        $this->assertSame([], array_filter(array_column($this->sent, 'action'), fn (string $a): bool => $a === 'backup.restore'));
    }

    public function test_lists_backups_and_targets_on_other_servers(): void
    {
        [$source, $target, $backup] = $this->pair();
        Site::factory()->forServer($source->server)->create(['domain' => 'same.test']);
        Site::factory()->forServer($target->server)->panel()->create(['domain' => 'panel.test']);
        $service = $this->service();
        $admin = $this->admin();

        $this->assertSame([$this->label($backup, $source)], $service->backups($admin, $target));
        $this->assertSame([[
            'site_id' => (string) $target->site_id,
            'domain' => 'third.test',
            'server_name' => (string) $target->server->name,
        ]], $service->targets($admin, $source));
    }

    /** @return array{Site, Site, Backup} */
    private function pair(): array
    {
        $source = Site::factory()->forServer(Server::factory()->create(['name' => 'source server']))->create(['domain' => 'source.test']);
        $target = Site::factory()->forServer(Server::factory()->create(['name' => 'third server']))->create(['domain' => 'third.test']);

        return [$source, $target, $this->makeBackup($source)];
    }

    /** @return array<string, string> */
    private function label(Backup $backup, Site $source): array
    {
        return [
            'id' => (string) $backup->id,
            'label' => '#'.$backup->id.' '.($backup->type ?: 'backup').' '.$source->domain.' '.($backup->created_at?->format('d-m-Y H:i') ?? ''),
        ];
    }

    private function service(): RestoreFromRemoteServerService
    {
        return app(RestoreFromRemoteServerService::class);
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('Super Admin');
    }

    private function fakeCopy(): void
    {
        $transfer = $this->getMockBuilder(RemoteBackupTransferService::class)
            ->onlyMethods(['copy', 'isAllowedPath'])
            ->getMock();
        $transfer->method('isAllowedPath')->willReturnCallback(fn (string $path): bool => str_starts_with($path, '/home/spikster/backups/'));
        $transfer->method('copy')->willReturnCallback(
            function (mixed $source, string $sourcePath, mixed $target, string $targetPath) {
                $this->copies[] = [
                    'source' => (string) $source->server_id,
                    'source_path' => $sourcePath,
                    'target' => (string) $target->server_id,
                    'target_path' => $targetPath,
                ];

                if (! $this->copyWorks) {
                    throw new \RuntimeException('copy failed');
                }
            }
        );
        $this->app->instance(RemoteBackupTransferService::class, $transfer);

        $local = $this->createMock(BackupTransferService::class);
        $local->method('delete')->willReturnCallback(function (mixed $server, string $path): void {
            $this->deletes[] = $path;
        });
        $this->app->instance(BackupTransferService::class, $local);
    }

    private function fakeRemote(): void
    {
        $remote = $this->createMock(RemoteDaemonService::class);
        $remote->method('send')->willReturnCallback(
            function (mixed $server, string $action, array $params = []) {
                $this->sent[] = ['action' => $action, 'params' => $params];

                return ['success' => true, 'output' => $action === 'backup.checksum' ? $this->remoteOutput : ''];
            }
        );
        $this->app->instance(RemoteDaemonService::class, $remote);
    }

    /** @param array<string, mixed> $overrides */
    private function makeBackup(Site $site, array $overrides = []): Backup
    {
        $path = '/home/spikster/backups/'.$site->site_id.'/site-full.tar.gz';
        $this->remoteOutput = hash('sha256', 'backup contents');

        return Backup::create(array_merge([
            'site_id' => $site->site_id,
            'server_id' => $site->server->server_id,
            'type' => 'full',
            'filename' => 'site-full.tar.gz',
            'filepath' => $path,
            'status' => 'completed',
            'storage_location' => 'local',
            'includes_database' => true,
            'includes_files' => true,
            'is_encrypted' => false,
            'checksum' => $this->remoteOutput,
        ], $overrides));
    }
}
