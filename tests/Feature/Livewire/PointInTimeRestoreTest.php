<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Backup\PointInTimeRestore;
use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\TestCase;

class PointInTimeRestoreTest extends TestCase
{
    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_panel_previews_and_queues_the_database_backup_before_the_chosen_time(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->forServer($server)->create(['domain' => 'site.test']);
        $this->makeBackup($site, '2026-12-05 10:00:00');
        $chosen = $this->makeBackup($site, '2026-12-05 12:00:00');
        $this->makeBackup($site, '2026-12-05 14:00:00');
        $this->captureRestoreParams();
        $this->actingAs($this->admin());

        Livewire::test(PointInTimeRestore::class, ['site' => $site])
            ->set('targetTime', '2026-12-05T13:00')
            ->assertSet('preview.backup_id', (string) $chosen->id)
            ->set('confirmed', true)
            ->call('restore')
            ->assertSee('Database restore queued from backup #'.$chosen->id.'.')
            ->assertSet('confirmed', false);

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($site->username, $this->restoreParams[0]['username']);
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
        $this->assertSame('false', $this->restoreParams[0]['restore_files']);
    }

    public function test_panel_needs_confirmation_and_a_valid_time(): void
    {
        $site = Site::factory()->create();
        $backup = $this->makeBackup($site, '2026-12-05 12:00:00');
        $this->captureRestoreParams();
        $this->actingAs($this->admin());

        Livewire::test(PointInTimeRestore::class, ['site' => $site])
            ->set('targetTime', '2026-12-05T13:00')
            ->call('restore')
            ->assertSee('Tick the confirmation box first.')
            ->set('confirmed', true)
            ->set('targetTime', 'not a date')
            ->call('restore')
            ->assertSee('Pick a valid date and time.');

        $this->assertCount(0, $this->restoreParams);
        $this->assertNotNull($backup);
    }

    public function test_panel_replays_logs_to_the_exact_second(): void
    {
        $site = Site::factory()->create();
        $backup = $this->makeBackup($site, '2026-12-05 12:00:00');
        $this->captureRestoreParams();
        $this->actingAs($this->admin());

        Livewire::test(PointInTimeRestore::class, ['site' => $site])
            ->set('targetTime', '2026-12-05T13:00:45')
            ->set('replayLogs', true)
            ->assertSet('preview.replay_to', '2026-12-05 13:00:45')
            ->set('confirmed', true)
            ->call('restore')
            ->assertSee('Database restore queued from backup #'.$backup->id.' with log replay to 2026-12-05 13:00:45.');

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame('2026-12-05 12:00:00', $this->restoreParams[0]['replay_from']);
        $this->assertSame('2026-12-05 13:00:45', $this->restoreParams[0]['replay_to']);
    }

    public function test_panel_denies_users_without_backup_access(): void
    {
        $site = Site::factory()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test(PointInTimeRestore::class, ['site' => $site])->assertForbidden();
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

    private function makeBackup(Site $site, string $completedAt): Backup
    {
        $path = tempnam(sys_get_temp_dir(), 'spikster-point-in-time-panel-').'.tar.gz';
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
            'created_at' => $completedAt,
            'updated_at' => $completedAt,
            'completed_at' => $completedAt,
        ]);
    }
}
