<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Backup\RestoreToOtherServer;
use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\BackupTransferService;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RestoreToOtherServerPanelTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    private string $remoteOutput = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->restoreParams = [];
        $this->fakeServices();
    }

    public function test_panel_lists_targets_and_queues_a_restore(): void
    {
        [$source, $target, $backup] = $this->pair();
        $this->actingAs($this->admin());

        Livewire::test(RestoreToOtherServer::class, ['site' => $source])
            ->assertSee('target.test')
            ->set('backupId', (string) $backup->id)
            ->set('targetSiteId', $target->site_id)
            ->set('confirmed', true)
            ->call('restoreToOtherServer')
            ->assertSee('Backup restore queued for target.test.')
            ->assertSet('confirmed', false);

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($target->username, $this->restoreParams[0]['username']);
        $this->assertSame('/home/'.$target->username.'/web', $this->restoreParams[0]['site_root']);
    }

    public function test_panel_can_queue_a_files_only_restore(): void
    {
        [$source, $target, $backup] = $this->pair();
        $this->actingAs($this->admin());

        Livewire::test(RestoreToOtherServer::class, ['site' => $source])
            ->set('backupId', (string) $backup->id)
            ->set('targetSiteId', $target->site_id)
            ->set('restoreDatabase', false)
            ->set('confirmed', true)
            ->call('restoreToOtherServer')
            ->assertSee('Backup restore queued for target.test.');

        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
        $this->assertSame('false', $this->restoreParams[0]['restore_database']);
    }

    public function test_panel_needs_confirmation_and_a_target(): void
    {
        [$source, $target, $backup] = $this->pair();
        $this->actingAs($this->admin());

        Livewire::test(RestoreToOtherServer::class, ['site' => $source])
            ->set('backupId', (string) $backup->id)
            ->set('targetSiteId', $target->site_id)
            ->call('restoreToOtherServer')
            ->assertSee('Tick the confirmation box first.')
            ->set('confirmed', true)
            ->set('targetSiteId', '')
            ->call('restoreToOtherServer')
            ->assertSee('Pick a backup and a target site.');

        $this->assertSame([], $this->restoreParams);
    }

    public function test_panel_denies_users_without_backup_permission(): void
    {
        [$source] = $this->pair();
        $this->actingAs(User::factory()->create());

        Livewire::test(RestoreToOtherServer::class, ['site' => $source])->assertForbidden();
    }

    public function test_page_opens_for_an_admin(): void
    {
        [$source] = $this->pair();

        $this->actingAs($this->admin())
            ->get(route('backups.restore-to-other-server', $source->site_id))
            ->assertOk()
            ->assertSee('Restore to another server');
    }

    /** @return array{Site, Site, Backup} */
    private function pair(): array
    {
        $source = Site::factory()->forServer(Server::factory()->create())->create(['domain' => 'source.test']);
        $target = Site::factory()->forServer(Server::factory()->create(['name' => 'other server']))->create(['domain' => 'target.test']);

        return [$source, $target, $this->makeBackup($source)];
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('Super Admin');
    }

    private function fakeServices(): void
    {
        $transfer = $this->createMock(BackupTransferService::class);
        $transfer->method('upload')->willReturn(true);
        $this->app->instance(BackupTransferService::class, $transfer);

        $remote = $this->createMock(RemoteDaemonService::class);
        $remote->method('send')->willReturnCallback(
            function (mixed $server, string $action, array $sent = []): array {
                if ($action === 'backup.restore') {
                    $this->restoreParams[] = $sent;
                }

                return ['success' => true, 'output' => $action === 'backup.checksum' ? $this->remoteOutput : ''];
            }
        );
        $this->app->instance(RemoteDaemonService::class, $remote);
    }

    private function makeBackup(Site $site): Backup
    {
        $path = tempnam(sys_get_temp_dir(), 'spikster-panel-other-server-').'.tar.gz';
        file_put_contents($path, 'backup contents');
        $this->remoteOutput = (string) hash_file('sha256', $path);

        return Backup::create([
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
            'checksum' => $this->remoteOutput,
        ]);
    }
}
