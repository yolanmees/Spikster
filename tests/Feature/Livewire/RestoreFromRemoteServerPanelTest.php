<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Backup\RestoreFromRemoteServer;
use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\BackupTransferService;
use App\Services\RemoteBackupTransferService;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RestoreFromRemoteServerPanelTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    private string $checksum = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->restoreParams = [];
        $this->checksum = hash('sha256', 'backup contents');
        $this->fakeServices();
    }

    public function test_panel_lists_remote_backups_and_queues_a_restore(): void
    {
        [$target, $backup, $source] = $this->pair();
        $this->actingAs($this->admin());

        Livewire::test(RestoreFromRemoteServer::class, ['site' => $target])
            ->assertSee('source.test')
            ->assertSee('third server')
            ->set('backupId', (string) $backup->id)
            ->set('targetSiteId', $target->site_id)
            ->set('confirmed', true)
            ->call('restoreFromRemoteServer')
            ->assertSee('Backup restore queued for third.test.')
            ->assertSet('confirmed', false);

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($target->username, $this->restoreParams[0]['username']);
        $this->assertSame('/home/'.$target->username.'/web', $this->restoreParams[0]['site_root']);
        $this->assertNotSame($source->site_id, $this->restoreParams[0]['username']);
    }

    public function test_panel_can_queue_a_files_only_restore(): void
    {
        [$target, $backup] = $this->pair();
        $this->actingAs($this->admin());

        Livewire::test(RestoreFromRemoteServer::class, ['site' => $target])
            ->set('backupId', (string) $backup->id)
            ->set('targetSiteId', $target->site_id)
            ->set('restoreDatabase', false)
            ->set('confirmed', true)
            ->call('restoreFromRemoteServer')
            ->assertSee('Backup restore queued for third.test.');

        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
        $this->assertSame('false', $this->restoreParams[0]['restore_database']);
    }

    public function test_panel_needs_confirmation_and_a_target(): void
    {
        [$target, $backup] = $this->pair();
        $this->actingAs($this->admin());

        Livewire::test(RestoreFromRemoteServer::class, ['site' => $target])
            ->set('backupId', (string) $backup->id)
            ->set('targetSiteId', $target->site_id)
            ->call('restoreFromRemoteServer')
            ->assertSee('Tick the confirmation box first.')
            ->set('confirmed', true)
            ->set('targetSiteId', '')
            ->call('restoreFromRemoteServer')
            ->assertSee('Pick a backup and a target site.');

        $this->assertSame([], $this->restoreParams);
    }

    public function test_panel_denies_users_without_backup_permission(): void
    {
        [$target] = $this->pair();
        $this->actingAs(User::factory()->create());

        Livewire::test(RestoreFromRemoteServer::class, ['site' => $target])->assertForbidden();
    }

    public function test_page_opens_for_an_admin(): void
    {
        [$target] = $this->pair();

        $this->actingAs($this->admin())
            ->get(route('backups.restore-from-remote-server', $target->site_id))
            ->assertOk()
            ->assertSee('Restore from another server');
    }

    /** @return array{Site, Backup, Site} */
    private function pair(): array
    {
        $source = Site::factory()->forServer(Server::factory()->create(['name' => 'source server']))->create(['domain' => 'source.test']);
        $target = Site::factory()->forServer(Server::factory()->create(['name' => 'third server']))->create(['domain' => 'third.test']);

        return [$target, $this->makeBackup($source), $source];
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('Super Admin');
    }

    private function fakeServices(): void
    {
        $transfer = $this->createMock(RemoteBackupTransferService::class);
        $transfer->method('isAllowedPath')->willReturnCallback(fn (string $path): bool => str_starts_with($path, '/home/spikster/backups/'));
        $this->app->instance(RemoteBackupTransferService::class, $transfer);

        $local = $this->createMock(BackupTransferService::class);
        $this->app->instance(BackupTransferService::class, $local);

        $remote = $this->createMock(RemoteDaemonService::class);
        $remote->method('send')->willReturnCallback(
            function (mixed $server, string $action, array $sent = []): array {
                if ($action === 'backup.restore') {
                    $this->restoreParams[] = $sent;
                }

                return ['success' => true, 'output' => $action === 'backup.checksum' ? $this->checksum : ''];
            }
        );
        $this->app->instance(RemoteDaemonService::class, $remote);
    }

    private function makeBackup(Site $site): Backup
    {
        return Backup::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server->server_id,
            'type' => 'full',
            'filename' => 'site-full.tar.gz',
            'filepath' => '/home/spikster/backups/'.$site->site_id.'/site-full.tar.gz',
            'status' => 'completed',
            'storage_location' => 'local',
            'includes_database' => true,
            'includes_files' => true,
            'is_encrypted' => false,
            'checksum' => $this->checksum,
        ]);
    }
}
