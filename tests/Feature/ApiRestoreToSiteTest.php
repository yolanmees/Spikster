<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiRestoreToSiteTest extends TestCase
{
    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_api_queues_a_restore_on_the_target_site(): void
    {
        $admin = $this->admin();
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create(['domain' => 'source.test']);
        $target = Site::factory()->forServer($server)->create(['domain' => 'target.test']);
        $backup = $this->makeBackup($source);
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-site", [
                'confirm' => true,
                'target_site_id' => $target->site_id,
                'restore_files' => true,
                'restore_database' => true,
            ])
            ->assertStatus(202)
            ->assertJsonPath('target_site_id', $target->site_id)
            ->assertSee('target.test');

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($target->username, $this->restoreParams[0]['username']);
        $this->assertSame($target->username, $this->restoreParams[0]['db_name']);
        $this->assertSame('/home/'.$target->username.'/web', $this->restoreParams[0]['site_root']);
    }

    public function test_api_needs_confirmation(): void
    {
        $admin = $this->admin();
        [$backup, $target] = $this->pair();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-site", ['target_site_id' => $target->site_id])
            ->assertStatus(422);
    }

    public function test_api_rejects_an_empty_selection(): void
    {
        $admin = $this->admin();
        [$backup, $target] = $this->pair();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-site", [
                'confirm' => true,
                'target_site_id' => $target->site_id,
                'restore_files' => false,
                'restore_database' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Pick files or the database to restore');
    }

    public function test_api_rejects_a_target_on_another_server(): void
    {
        $admin = $this->admin();
        $backup = $this->makeBackup(Site::factory()->create());
        $target = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-site", [
                'confirm' => true,
                'target_site_id' => $target->site_id,
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Backup cannot be restored to that site');
    }

    public function test_api_denies_users_without_backup_permission(): void
    {
        [$backup, $target] = $this->pair();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.User::factory()->create()->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-site", [
                'confirm' => true,
                'target_site_id' => $target->site_id,
            ])
            ->assertStatus(403);
    }

    /** @return array{Backup, Site} */
    private function pair(): array
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($server)->create();

        return [$this->makeBackup($source), $target];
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
        $path = tempnam(sys_get_temp_dir(), 'spikster-api-restore-to-site-').'.tar.gz';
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
