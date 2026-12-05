<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiRestoreAllSitesTest extends TestCase
{
    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_api_queues_restores_for_all_sites(): void
    {
        $user = $this->admin();
        $this->makeBackup(Site::factory()->create());
        $this->makeBackup(Site::factory()->create());
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken)
            ->postJson('/api/backups/restore-all', [
                'confirm' => true,
                'restore_database' => true,
                'restore_files' => true,
            ])
            ->assertStatus(202)
            ->assertJsonPath('queued', 2)
            ->assertJsonPath('skipped', 0)
            ->assertJsonCount(2, 'results');

        $this->assertCount(2, $this->restoreParams);
    }

    public function test_api_needs_confirmation(): void
    {
        $user = $this->admin();
        $this->makeBackup(Site::factory()->create());
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken)
            ->postJson('/api/backups/restore-all', ['restore_files' => true])
            ->assertStatus(422);
    }

    public function test_api_rejects_an_empty_selection(): void
    {
        $user = $this->admin();
        $this->makeBackup(Site::factory()->create());
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken)
            ->postJson('/api/backups/restore-all', [
                'confirm' => true,
                'restore_files' => false,
                'restore_database' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Pick files or the database to restore');
    }

    public function test_api_denies_users_without_backup_permission(): void
    {
        $user = User::factory()->create();
        $this->makeBackup(Site::factory()->create());
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken)
            ->postJson('/api/backups/restore-all', ['confirm' => true])
            ->assertStatus(403);
    }

    public function test_api_reports_a_skipped_site(): void
    {
        $user = $this->admin();
        $this->makeBackup(Site::factory()->create(['domain' => 'a-ready.test']));
        Site::factory()->create(['domain' => 'z-empty.test']);
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken)
            ->postJson('/api/backups/restore-all', ['confirm' => true])
            ->assertStatus(202)
            ->assertJsonPath('queued', 1)
            ->assertJsonPath('skipped', 1)
            ->assertJsonPath('results.1.reason', 'No finished backup');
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
        $path = tempnam(sys_get_temp_dir(), 'spikster-restore-all-').'.tar.gz';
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
