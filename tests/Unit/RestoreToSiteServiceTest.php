<?php

namespace Tests\Unit;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use App\Services\RestoreToSiteService;
use Database\Seeders\RolesAndPermissionsSeeder;

class RestoreToSiteServiceTest extends UnitTestCase
{
    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_queues_the_backup_with_the_target_site_details(): void
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($server)->create();
        $backup = $this->makeBackup($source);
        $this->captureRestoreParams();

        $queued = $this->service()->restore($backup, $target, true, true, '', $this->admin());

        $this->assertTrue($queued);
        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($backup->filepath, $this->restoreParams[0]['archive']);
        $this->assertSame($target->username, $this->restoreParams[0]['username']);
        $this->assertSame($target->username, $this->restoreParams[0]['db_name']);
        $this->assertSame('/home/'.$target->username.'/web', $this->restoreParams[0]['site_root']);
        $this->assertSame($target->server->database, $this->restoreParams[0]['db_root']);
    }

    public function test_rejects_a_target_on_another_server(): void
    {
        $source = Site::factory()->create();
        $target = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $queued = $this->service()->restore($this->makeBackup($source), $target, true, true, '', $this->admin());

        $this->assertFalse($queued);
    }

    public function test_rejects_the_source_site_as_target(): void
    {
        $source = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $queued = $this->service()->restore($this->makeBackup($source), $source, true, true, '', $this->admin());

        $this->assertFalse($queued);
    }

    public function test_rejects_a_panel_site_as_target(): void
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($server)->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $queued = $this->service()->restore($this->makeBackup($source), $target, true, true, '', $this->admin());

        $this->assertFalse($queued);
    }

    public function test_rejects_a_missing_part_and_an_empty_selection(): void
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($server)->create();
        $backup = $this->makeBackup($source, ['includes_database' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->assertFalse($this->service()->restore($backup, $target, false, false, '', $this->admin()));
        $this->assertFalse($this->service()->restore($backup, $target, true, true, '', $this->admin()));
    }

    public function test_rejects_a_user_without_backup_access(): void
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        $target = Site::factory()->forServer($server)->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $queued = $this->service()->restore($this->makeBackup($source), $target, true, true, '', User::factory()->create());

        $this->assertFalse($queued);
    }

    public function test_lists_only_sites_on_the_same_server(): void
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create(['domain' => 'source.test']);
        Site::factory()->forServer($server)->create(['domain' => 'target.test']);
        Site::factory()->forServer($server)->panel()->create(['domain' => 'panel.test']);
        Site::factory()->create(['domain' => 'other.test']);

        $targets = $this->service()->targets($this->admin(), $source);

        $this->assertSame([['site_id' => (string) Site::where('domain', 'target.test')->firstOrFail()->site_id, 'domain' => 'target.test']], $targets);
    }

    private function service(): RestoreToSiteService
    {
        return app(RestoreToSiteService::class);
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

    /** @param array<string, mixed> $overrides */
    private function makeBackup(Site $site, array $overrides = []): Backup
    {
        $path = tempnam(sys_get_temp_dir(), 'spikster-restore-to-site-').'.tar.gz';
        file_put_contents($path, 'backup contents');

        return Backup::create(array_merge([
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
        ], $overrides));
    }
}
