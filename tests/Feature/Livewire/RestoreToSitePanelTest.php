<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Backup\RestoreToSite;
use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RestoreToSitePanelTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_panel_lists_targets_and_queues_a_restore(): void
    {
        [$source, $target, $backup] = $this->pair();
        $this->captureRestoreParams();
        $this->actingAs($this->admin());

        Livewire::test(RestoreToSite::class, ['site' => $source])
            ->assertSee('target.test')
            ->set('backupId', (string) $backup->id)
            ->set('targetSiteId', $target->site_id)
            ->set('confirmed', true)
            ->call('restoreToSite')
            ->assertSee('Backup restore queued for target.test.')
            ->assertSet('confirmed', false);

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($target->username, $this->restoreParams[0]['username']);
        $this->assertSame($target->username, $this->restoreParams[0]['db_name']);
        $this->assertSame('/home/'.$target->username.'/web', $this->restoreParams[0]['site_root']);
    }

    public function test_panel_can_queue_a_files_only_restore(): void
    {
        [$source, $target, $backup] = $this->pair();
        $this->captureRestoreParams();
        $this->actingAs($this->admin());

        Livewire::test(RestoreToSite::class, ['site' => $source])
            ->set('backupId', (string) $backup->id)
            ->set('targetSiteId', $target->site_id)
            ->set('restoreDatabase', false)
            ->set('confirmed', true)
            ->call('restoreToSite')
            ->assertSee('Backup restore queued for target.test.');

        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
        $this->assertSame('false', $this->restoreParams[0]['restore_database']);
    }

    public function test_panel_needs_confirmation_and_a_target(): void
    {
        [$source, $target, $backup] = $this->pair();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);
        $this->actingAs($this->admin());

        Livewire::test(RestoreToSite::class, ['site' => $source])
            ->set('backupId', (string) $backup->id)
            ->set('targetSiteId', $target->site_id)
            ->call('restoreToSite')
            ->assertSee('Tick the confirmation box first.')
            ->set('confirmed', true)
            ->set('targetSiteId', '')
            ->call('restoreToSite')
            ->assertSee('Pick a backup and a target site.');
    }

    public function test_panel_denies_users_without_backup_permission(): void
    {
        [$source] = $this->pair();
        $this->actingAs(User::factory()->create());

        Livewire::test(RestoreToSite::class, ['site' => $source])->assertForbidden();
    }

    /** @return array{Site, Site, Backup} */
    private function pair(): array
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create(['domain' => 'source.test']);
        $target = Site::factory()->forServer($server)->create(['domain' => 'target.test']);

        return [$source, $target, $this->makeBackup($source)];
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('Super Admin');
    }

    private function captureRestoreParams(): void
    {
        $this->restoreParams = [];
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(
            function (string $action, array $sent): array {
                if ($action === 'backup.restore') {
                    $this->restoreParams[] = $sent;
                }

                return ['success' => true, 'output' => ''];
            }
        );
        $this->app->instance(DaemonService::class, $daemon);
    }

    private function makeBackup(Site $site): Backup
    {
        $path = tempnam(sys_get_temp_dir(), 'spikster-panel-restore-to-site-').'.tar.gz';
        file_put_contents($path, 'backup contents');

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
            'checksum' => hash_file('sha256', $path),
        ]);
    }
}
