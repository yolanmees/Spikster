<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Backup\BackupsTable;
use App\Models\Backup;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BackupSelectiveRestoreTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_panel_can_restore_files_only(): void
    {
        $site = Site::factory()->create();
        $backup = $this->makeBackup($site, true, true);
        $this->captureRestoreParams();
        $this->actingAs($this->userWithRole('Super Admin'));

        Livewire::test(BackupsTable::class, ['site' => $site])
            ->call('openRestoreModal', $backup->id)
            ->assertSet('restoreDatabase', true)
            ->assertSet('restoreFiles', true)
            ->set('restoreDatabase', false)
            ->call('confirmRestore')
            ->assertSet('showRestoreModal', false)
            ->assertSee('Backup restore queued successfully!');

        $this->assertSame('false', $this->restoreParams[0]['restore_database']);
        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
    }

    public function test_empty_selection_is_blocked_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $backup = $this->makeBackup($site, true, true);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);
        $this->actingAs($this->userWithRole('Super Admin'));

        Livewire::test(BackupsTable::class, ['site' => $site])
            ->call('openRestoreModal', $backup->id)
            ->set('restoreDatabase', false)
            ->set('restoreFiles', false)
            ->call('confirmRestore')
            ->assertSet('showRestoreModal', true)
            ->assertSet('restoreMessage', 'Pick files or the database to restore.');
    }

    public function test_database_only_backup_opens_with_only_database_selected(): void
    {
        $site = Site::factory()->create();
        $backup = $this->makeBackup($site, true, false);
        $this->actingAs($this->userWithRole('Super Admin'));

        Livewire::test(BackupsTable::class, ['site' => $site])
            ->call('openRestoreModal', $backup->id)
            ->assertSet('restoreDatabase', true)
            ->assertSet('restoreFiles', false);
    }

    public function test_restore_is_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $backup = $this->makeBackup($site, true, true);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);
        $this->actingAs(User::factory()->create());

        Livewire::test(BackupsTable::class, ['site' => $site])
            ->call('openRestoreModal', $backup->id)
            ->assertForbidden();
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

    private function makeBackup(Site $site, bool $database, bool $files): Backup
    {
        $path = tempnam(sys_get_temp_dir(), 'spikster-restore-').'.tar.gz';
        file_put_contents($path, 'backup contents');

        return Backup::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server->server_id,
            'type' => 'full',
            'filename' => 'backup.tar.gz',
            'filepath' => $path,
            'status' => 'completed',
            'storage_location' => 'local',
            'includes_database' => $database,
            'includes_files' => $files,
            'checksum' => hash_file('sha256', $path),
        ]);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }
}
