<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\BackupTransferService;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiRestoreToOtherServerTest extends TestCase
{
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

    public function test_api_queues_a_restore_on_a_site_on_another_server(): void
    {
        $admin = $this->admin();
        [$source, $target, $backup] = $this->pair();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-other-server", [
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
        [, $target, $backup] = $this->pair();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-other-server", ['target_site_id' => $target->site_id])
            ->assertStatus(422);

        $this->assertSame([], $this->restoreParams);
    }

    public function test_api_rejects_an_empty_selection(): void
    {
        $admin = $this->admin();
        [, $target, $backup] = $this->pair();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-other-server", [
                'confirm' => true,
                'target_site_id' => $target->site_id,
                'restore_files' => false,
                'restore_database' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Pick files or the database to restore');
    }

    public function test_api_rejects_a_target_on_the_source_server(): void
    {
        $admin = $this->admin();
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($server)->create();
        $backup = $this->makeBackup($source);

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-other-server", [
                'confirm' => true,
                'target_site_id' => $target->site_id,
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Backup cannot be restored to that server');
    }

    public function test_api_denies_users_without_backup_permission(): void
    {
        [, $target, $backup] = $this->pair();
        $user = User::factory()->create();

        $this->withHeader('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-other-server", [
                'confirm' => true,
                'target_site_id' => $target->site_id,
            ])
            ->assertStatus(403);
    }

    public function test_api_needs_a_long_password_for_an_encrypted_backup(): void
    {
        $admin = $this->admin();
        [, $target, $backup] = $this->pair();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('test')->plainTextToken)
            ->postJson("/api/backups/{$backup->id}/restore-to-other-server", [
                'confirm' => true,
                'target_site_id' => $target->site_id,
                'password' => 'short',
            ])
            ->assertStatus(422);
    }

    /** @return array{Site, Site, Backup} */
    private function pair(): array
    {
        $source = Site::factory()->forServer(Server::factory()->create())->create(['domain' => 'source.test']);
        $target = Site::factory()->forServer(Server::factory()->create())->create(['domain' => 'target.test']);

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
        $path = tempnam(sys_get_temp_dir(), 'spikster-api-other-server-').'.tar.gz';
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
