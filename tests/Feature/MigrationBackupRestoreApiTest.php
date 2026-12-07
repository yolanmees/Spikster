<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\BackupTransferService;
use App\Services\DaemonService;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MigrationBackupRestoreApiTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    /** @var array<int, array<string, string>> */
    private array $remoteParams = [];

    private string $uploadedPath = '';

    /** @var list<string> */
    private array $tempPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Server::factory()->default()->create(['name' => 'Default Server', 'ip' => '10.0.0.1']);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempPaths as $path) {
            if (is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                (new Process(['rm', '-rf', $path]))->run();
            }
        }

        parent::tearDown();
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    private function target(): Site
    {
        $server = Server::where('default', true)->firstOrFail();

        return Site::factory()->forServer($server)->create(['domain' => 'restore-api.example.com']);
    }

    /**
     * @param  list<string>  $parts
     */
    private function backupFile(array $parts = ['files.tar.gz', 'database.sql.gz']): UploadedFile
    {
        $dir = sys_get_temp_dir().'/spikster-restore-api-'.Str::random(12);
        mkdir($dir.'/export', 0755, true);
        $this->tempPaths[] = $dir;
        file_put_contents($dir.'/export/migration.json', json_encode(['databases' => []]));
        foreach ($parts as $part) {
            file_put_contents($dir.'/'.$part, $part);
        }
        $archive = $dir.'.tar.gz';
        $this->tempPaths[] = $archive;
        (new Process(['tar', '-czf', $archive, '-C', $dir, '.']))->mustRun();

        return new UploadedFile($archive, 'migration-backup.tar.gz', 'application/gzip', null, true);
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

                return ['success' => true, 'output' => 'restored'];
            }
        );
        $this->app->instance(DaemonService::class, $daemon);
    }

    private function captureRemoteRestore(): void
    {
        $this->remoteParams = [];
        $this->uploadedPath = '';

        $transfer = $this->createMock(BackupTransferService::class);
        $transfer->method('upload')->willReturnCallback(
            function (Server $server, string $local, string $remote): bool {
                $this->uploadedPath = $local;

                return true;
            }
        );
        $this->app->instance(BackupTransferService::class, $transfer);

        $remote = $this->createMock(RemoteDaemonService::class);
        $remote->method('send')->willReturnCallback(
            function (Server $server, string $action, array $sent = []): array {
                if ($action === 'backup.restore') {
                    $this->remoteParams[] = $sent;
                }

                return [
                    'success' => true,
                    'output' => $action === 'backup.checksum' ? (string) hash_file('sha256', $this->uploadedPath) : '',
                ];
            }
        );
        $this->app->instance(RemoteDaemonService::class, $remote);
    }

    public function test_api_queues_a_restore_to_a_site_on_another_server(): void
    {
        $this->target();
        $otherServer = Server::factory()->create(['name' => 'Other Server', 'ip' => '10.0.0.2']);
        $remote = Site::factory()->forServer($otherServer)->create(['domain' => 'remote-api.example.com']);
        $this->captureRemoteRestore();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.$this->admin()->createToken('restore-remote')->plainTextToken)
            ->post('/api/migrations/restore-backup', [
                'confirm' => true,
                'target_site_id' => $remote->site_id,
                'restore_files' => true,
                'restore_database' => false,
                'file' => $this->backupFile(),
            ])
            ->assertStatus(202)
            ->assertJsonPath('target_site_id', $remote->site_id)
            ->assertSee('remote-api.example.com');

        $this->assertCount(1, $this->remoteParams);
        $this->assertSame($remote->username, $this->remoteParams[0]['username']);
        $this->assertSame('/home/'.$remote->username.'/web', $this->remoteParams[0]['site_root']);
        $this->assertSame('true', $this->remoteParams[0]['restore_files']);
        $this->assertSame('false', $this->remoteParams[0]['restore_database']);
        $this->assertCount(0, $this->restoreParams);
    }

    public function test_api_queues_a_migration_backup_restore(): void
    {
        $target = $this->target();
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.$this->admin()->createToken('restore')->plainTextToken)
            ->post('/api/migrations/restore-backup', [
                'confirm' => true,
                'target_site_id' => $target->site_id,
                'restore_files' => true,
                'restore_database' => true,
                'file' => $this->backupFile(),
            ])
            ->assertStatus(202)
            ->assertJsonPath('target_site_id', $target->site_id)
            ->assertJsonPath('restore_files', true)
            ->assertJsonPath('restore_database', true)
            ->assertSee('restore-api.example.com');

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($target->username, $this->restoreParams[0]['username']);
        $this->assertSame('/home/'.$target->username.'/web', $this->restoreParams[0]['site_root']);
        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
    }

    public function test_api_restores_files_only(): void
    {
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.$this->admin()->createToken('restore')->plainTextToken)
            ->post('/api/migrations/restore-backup', [
                'confirm' => true,
                'target_site_id' => $this->target()->site_id,
                'restore_files' => true,
                'restore_database' => false,
                'file' => $this->backupFile(),
            ])
            ->assertStatus(202);

        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
        $this->assertSame('false', $this->restoreParams[0]['restore_database']);
    }

    public function test_api_needs_confirmation_and_a_selection(): void
    {
        $target = $this->target();
        $this->captureRestoreParams();
        $headers = ['Authorization' => 'Bearer '.$this->admin()->createToken('restore')->plainTextToken];

        $this->withHeaders($headers)
            ->post('/api/migrations/restore-backup', [
                'target_site_id' => $target->site_id,
                'file' => $this->backupFile(),
            ])
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->post('/api/migrations/restore-backup', [
                'confirm' => true,
                'target_site_id' => $target->site_id,
                'restore_files' => false,
                'restore_database' => false,
                'file' => $this->backupFile(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Pick files or the database to restore');

        $this->assertCount(0, $this->restoreParams);
    }

    public function test_api_rejects_a_missing_part(): void
    {
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.$this->admin()->createToken('restore')->plainTextToken)
            ->post('/api/migrations/restore-backup', [
                'confirm' => true,
                'target_site_id' => $this->target()->site_id,
                'restore_database' => true,
                'file' => $this->backupFile(['files.tar.gz']),
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Migration backup cannot be restored to that site');

        $this->assertCount(0, $this->restoreParams);
    }

    public function test_api_rejects_a_target_on_another_server(): void
    {
        $this->captureRestoreParams();
        $other = Site::factory()->create();

        $this->withHeader('Authorization', 'Bearer '.$this->admin()->createToken('restore')->plainTextToken)
            ->post('/api/migrations/restore-backup', [
                'confirm' => true,
                'target_site_id' => $other->site_id,
                'file' => $this->backupFile(),
            ])
            ->assertStatus(400);

        $this->assertCount(0, $this->restoreParams);
    }

    public function test_guest_and_user_without_backup_rights_are_refused(): void
    {
        $this->post('/api/migrations/restore-backup', [
            'confirm' => true,
            'target_site_id' => $this->target()->site_id,
            'file' => $this->backupFile(),
        ])->assertStatus(401);

        $this->withHeader('Authorization', 'Bearer '.User::factory()->create()->createToken('no-rights')->plainTextToken)
            ->post('/api/migrations/restore-backup', [
                'confirm' => true,
                'target_site_id' => $this->target()->site_id,
                'file' => $this->backupFile(),
            ])
            ->assertStatus(403);
    }
}
