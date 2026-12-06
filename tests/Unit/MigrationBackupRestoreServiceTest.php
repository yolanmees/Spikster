<?php

namespace Tests\Unit;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use App\Services\MigrationBackupRestoreService;
use App\Services\RestoreToOtherServerService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class MigrationBackupRestoreServiceTest extends UnitTestCase
{
    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    /** @var list<string> */
    private array $tempPaths = [];

    /** @var list<string> */
    private array $archiveEntries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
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

    public function test_restores_both_parts_through_the_backup_service(): void
    {
        $target = $this->target();
        $this->captureRestoreParams();

        $this->assertTrue($this->service()->restore(
            $this->admin(),
            $this->backupFile(['files.tar.gz', 'database.sql.gz']),
            $target,
            true,
            true
        ));

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($target->username, $this->restoreParams[0]['username']);
        $this->assertSame($target->username, $this->restoreParams[0]['db_name']);
        $this->assertSame('/home/'.$target->username.'/web', $this->restoreParams[0]['site_root']);
        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
        $this->assertContains('migration/files.tar.gz', $this->archiveEntries);
        $this->assertContains('migration/database.sql.gz', $this->archiveEntries);
    }

    public function test_files_only_restore_leaves_the_database_out(): void
    {
        $this->captureRestoreParams();

        $this->assertTrue($this->service()->restore(
            $this->admin(),
            $this->backupFile(['files.tar.gz', 'database.sql.gz']),
            $this->target(),
            true,
            false
        ));

        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
        $this->assertSame('false', $this->restoreParams[0]['restore_database']);
        $this->assertContains('migration/files.tar.gz', $this->archiveEntries);
        $this->assertNotContains('migration/database.sql.gz', $this->archiveEntries);
    }

    public function test_missing_part_does_not_reach_the_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->assertFalse($this->service()->restore(
            $this->admin(),
            $this->backupFile(['files.tar.gz']),
            $this->target(),
            true,
            true
        ));
    }

    public function test_empty_selection_does_not_reach_the_daemon(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->assertFalse($this->service()->restore(
            $this->admin(),
            $this->backupFile(['files.tar.gz', 'database.sql.gz']),
            $this->target(),
            false,
            false
        ));
    }

    public function test_panel_sites_and_other_users_are_blocked(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $server = Server::factory()->default()->create();
        $panel = Site::factory()->forServer($server)->panel()->create();
        $file = $this->backupFile(['files.tar.gz', 'database.sql.gz']);

        $this->assertFalse($this->service()->restore($this->admin(), $file, $panel, true, true));
        $this->assertFalse($this->service()->restore(User::factory()->create(), $file, $this->target(), true, true));
    }

    public function test_remote_target_uses_the_cross_server_restore_service(): void
    {
        $source = $this->target();
        $remote = Site::factory()->forServer(Server::factory()->create(['name' => 'other server']))->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $cross = $this->createMock(RestoreToOtherServerService::class);
        $cross->expects($this->once())->method('restore')->willReturnCallback(
            function (Backup $backup, Site $target, bool $files, bool $database, string $password, ?Authenticatable $user) use ($source, $remote): bool {
                $this->assertSame($remote->site_id, $target->site_id);
                $this->assertSame($source->site_id, $backup->site_id);
                $this->assertSame($source->server_id, $backup->server_id);
                $this->assertTrue($files);
                $this->assertTrue($database);
                $this->assertSame('', $password);

                return true;
            }
        );
        $this->app->instance(RestoreToOtherServerService::class, $cross);

        $this->assertTrue($this->service()->restore(
            $this->admin(),
            $this->backupFile(['files.tar.gz', 'database.sql.gz']),
            $remote,
            true,
            true
        ));
    }

    public function test_remote_target_needs_a_local_source_site(): void
    {
        Server::factory()->default()->create();
        $remote = Site::factory()->forServer(Server::factory()->create())->create();

        $cross = $this->createMock(RestoreToOtherServerService::class);
        $cross->expects($this->never())->method('restore');
        $this->app->instance(RestoreToOtherServerService::class, $cross);

        $this->assertFalse($this->service()->restore(
            $this->admin(),
            $this->backupFile(['files.tar.gz', 'database.sql.gz']),
            $remote,
            true,
            true
        ));
    }

    public function test_archive_without_a_migration_export_is_rejected(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $dir = sys_get_temp_dir().'/spikster-restore-bad-'.Str::random(12);
        mkdir($dir, 0755, true);
        $this->tempPaths[] = $dir;
        file_put_contents($dir.'/files.tar.gz', 'files');
        $archive = $dir.'.tar.gz';
        $this->tempPaths[] = $archive;
        (new Process(['tar', '-czf', $archive, '-C', $dir, '.']))->mustRun();

        $this->assertFalse($this->service()->restore(
            $this->admin(),
            new UploadedFile($archive, 'bad.tar.gz', 'application/gzip', null, true),
            $this->target(),
            true,
            false
        ));
    }

    private function service(): MigrationBackupRestoreService
    {
        return app(MigrationBackupRestoreService::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    private function target(): Site
    {
        $server = Server::factory()->default()->create();

        return Site::factory()->forServer($server)->create(['domain' => 'restore-target.example.com']);
    }

    /**
     * @param  list<string>  $parts
     */
    private function backupFile(array $parts): UploadedFile
    {
        $dir = sys_get_temp_dir().'/spikster-restore-unit-'.Str::random(12);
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
        $this->archiveEntries = [];
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(
            function (string $action, array $sent): array {
                if ($action === 'backup.restore') {
                    $this->restoreParams[] = $sent;
                    $output = (new Process(['tar', '-tzf', $sent['archive']]))->mustRun()->getOutput();
                    $this->archiveEntries = explode("\n", trim($output));
                }

                return ['success' => true, 'output' => 'restored'];
            }
        );
        $this->app->instance(DaemonService::class, $daemon);
    }
}
