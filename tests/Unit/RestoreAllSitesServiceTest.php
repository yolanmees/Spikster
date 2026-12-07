<?php

namespace Tests\Unit;

use App\Models\Backup;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use App\Services\RestoreAllSitesService;
use Database\Seeders\RolesAndPermissionsSeeder;

class RestoreAllSitesServiceTest extends UnitTestCase
{
    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_queues_a_restore_for_each_site(): void
    {
        $first = Site::factory()->create(['domain' => 'first.test']);
        $second = Site::factory()->create(['domain' => 'second.test']);
        $this->makeBackup($first);
        $this->makeBackup($second);
        $this->captureRestoreParams();

        $outcome = $this->service()->restoreAll($this->admin(), true, true);

        $this->assertSame(2, $outcome['queued']);
        $this->assertSame(0, $outcome['skipped']);
        $this->assertCount(2, $this->restoreParams);
        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
        $this->assertSame(['first.test', 'second.test'], array_column($outcome['results'], 'domain'));
    }

    public function test_uses_the_newest_completed_backup_of_a_site(): void
    {
        $site = Site::factory()->create();
        $old = $this->makeBackup($site, ['created_at' => now()->subDay()]);
        $new = $this->makeBackup($site, ['created_at' => now()]);
        $this->captureRestoreParams();

        $outcome = $this->service()->restoreAll($this->admin(), true, true);

        $this->assertSame(1, $outcome['queued']);
        $this->assertSame($new->filepath, $this->restoreParams[0]['archive']);
        $this->assertNotSame($old->filepath, $this->restoreParams[0]['archive']);
    }

    public function test_skips_sites_without_a_finished_backup(): void
    {
        $withBackup = Site::factory()->create(['domain' => 'a-ready.test']);
        Site::factory()->create(['domain' => 'z-empty.test']);
        $this->makeBackup($withBackup);
        $this->captureRestoreParams();

        $outcome = $this->service()->restoreAll($this->admin(), true, true);

        $this->assertSame(1, $outcome['queued']);
        $this->assertSame(1, $outcome['skipped']);
        $this->assertSame([
            'domain' => 'z-empty.test',
            'reason' => 'No finished backup',
        ], [
            'domain' => $outcome['results'][1]['domain'],
            'reason' => $outcome['results'][1]['reason'],
        ]);
    }

    public function test_skips_an_encrypted_backup(): void
    {
        $site = Site::factory()->create();
        $this->makeBackup($site, ['is_encrypted' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $outcome = $this->service()->restoreAll($this->admin(), true, true);

        $this->assertSame(0, $outcome['queued']);
        $this->assertSame('Encrypted backup needs a password', $outcome['results'][0]['reason']);
    }

    public function test_skips_a_backup_without_the_chosen_part(): void
    {
        $site = Site::factory()->create();
        $this->makeBackup($site, ['includes_files' => false]);
        $this->captureRestoreParams();

        $outcome = $this->service()->restoreAll($this->admin(), true, true);

        $this->assertSame(0, $outcome['queued']);
        $this->assertSame('Latest backup has no files', $outcome['results'][0]['reason']);
        $this->assertCount(0, $this->restoreParams);
    }

    public function test_skips_a_backup_with_a_bad_checksum(): void
    {
        $site = Site::factory()->create();
        $this->makeBackup($site, ['checksum' => str_repeat('0', 64)]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $outcome = $this->service()->restoreAll($this->admin(), true, true);

        $this->assertSame('Backup integrity check failed', $outcome['results'][0]['reason']);
    }

    public function test_skips_sites_the_user_cannot_manage(): void
    {
        Site::factory()->create();
        $this->makeBackup(Site::factory()->create());
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $outcome = $this->service()->restoreAll(User::factory()->create(), true, true);

        $this->assertSame([], $outcome['results']);
        $this->assertSame(0, $outcome['queued']);
    }

    public function test_empty_selection_queues_nothing(): void
    {
        $this->makeBackup(Site::factory()->create());
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $outcome = $this->service()->restoreAll($this->admin(), false, false);

        $this->assertSame([], $outcome['results']);
    }

    private function service(): RestoreAllSitesService
    {
        return app(RestoreAllSitesService::class);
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
        $path = tempnam(sys_get_temp_dir(), 'spikster-restore-all-').'.tar.gz';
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
