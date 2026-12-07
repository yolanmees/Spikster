<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiPointInTimeRestoreTest extends TestCase
{
    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_api_queues_the_database_backup_before_the_chosen_time(): void
    {
        $admin = $this->admin();
        $site = Site::factory()->create(['domain' => 'site.test']);
        $this->makeBackup($site, '2026-12-05 12:00:00');
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson('/api/backups/point-in-time', [
                'confirm' => true,
                'site_id' => $site->site_id,
                'target_time' => '2026-12-05T13:00',
            ])
            ->assertStatus(202)
            ->assertJsonPath('site_id', $site->site_id)
            ->assertSee('site.test');

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($site->username, $this->restoreParams[0]['username']);
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
        $this->assertSame('false', $this->restoreParams[0]['restore_files']);
    }

    public function test_api_needs_confirmation_and_a_valid_time(): void
    {
        $admin = $this->admin();
        $site = Site::factory()->create();
        $this->captureRestoreParams();
        $headers = ['Authorization' => 'Bearer '.$admin->createToken('test')->plainTextToken];

        $this->withHeaders($headers)
            ->postJson('/api/backups/point-in-time', ['site_id' => $site->site_id, 'target_time' => '2026-12-05T13:00'])
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->postJson('/api/backups/point-in-time', [
                'confirm' => true,
                'site_id' => $site->site_id,
                'target_time' => 'yesterday',
            ])
            ->assertStatus(422);

        $this->assertCount(0, $this->restoreParams);
    }

    public function test_api_replays_logs_to_the_exact_second(): void
    {
        $admin = $this->admin();
        $site = Site::factory()->create();
        $this->makeBackup($site, '2026-12-05 12:00:00');
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson('/api/backups/point-in-time', [
                'confirm' => true,
                'site_id' => $site->site_id,
                'target_time' => '2026-12-05T13:00:45',
                'replay_logs' => true,
            ])
            ->assertStatus(202)
            ->assertSee('log replay to 2026-12-05 13:00:45');

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame('2026-12-05 12:00:00', $this->restoreParams[0]['replay_from']);
        $this->assertSame('2026-12-05 13:00:45', $this->restoreParams[0]['replay_to']);
    }

    public function test_api_reports_when_no_backup_fits_the_time(): void
    {
        $admin = $this->admin();
        $site = Site::factory()->create();
        $this->makeBackup($site, '2026-12-05 14:00:00');
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson('/api/backups/point-in-time', [
                'confirm' => true,
                'site_id' => $site->site_id,
                'target_time' => '2026-12-05T13:00',
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'No database backup can be restored at that time');

        $this->assertCount(0, $this->restoreParams);
    }

    public function test_api_denies_users_without_backup_permission(): void
    {
        $site = Site::factory()->create();
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.User::factory()->create()->createToken('test')->plainTextToken)
            ->postJson('/api/backups/point-in-time', [
                'confirm' => true,
                'site_id' => $site->site_id,
                'target_time' => '2026-12-05T13:00',
            ])
            ->assertStatus(403);

        $this->assertCount(0, $this->restoreParams);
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
        $path = tempnam(sys_get_temp_dir(), 'spikster-point-in-time-api-').'.tar.gz';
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
