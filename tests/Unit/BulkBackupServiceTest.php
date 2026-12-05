<?php

namespace Tests\Unit;

use App\Models\Backup;
use App\Models\Site;
use App\Models\User;
use App\Services\BackupService;
use App\Services\BulkBackupService;
use Database\Seeders\RolesAndPermissionsSeeder;

class BulkBackupServiceTest extends UnitTestCase
{
    /** @var array<int, string> */
    private array $backedUp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->backedUp = [];
    }

    public function test_queues_a_backup_for_each_selected_site(): void
    {
        $first = Site::factory()->create();
        $second = Site::factory()->create();
        $this->captureBackups();

        $outcome = $this->service()->backup([$first->site_id, $second->site_id], $this->admin());

        $this->assertSame(2, $outcome['queued']);
        $this->assertSame(0, $outcome['skipped']);
        $this->assertSame(0, $outcome['failed']);
        $expected = [$first->site_id, $second->site_id];
        $actual = $this->backedUp;
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
        $this->assertSame(['queued', 'queued'], array_column($outcome['results'], 'status'));
    }

    public function test_skips_panel_sites(): void
    {
        $site = Site::factory()->create();
        $panel = Site::factory()->panel()->create();
        $this->captureBackups();

        $outcome = $this->service()->backup([$site->site_id, $panel->site_id], $this->admin());

        $this->assertSame(1, $outcome['queued']);
        $this->assertSame(1, $outcome['skipped']);
        $this->assertSame([$site->site_id], $this->backedUp);
    }

    public function test_skips_sites_without_backup_access(): void
    {
        $site = Site::factory()->create();
        $backupService = $this->createMock(BackupService::class);
        $backupService->expects($this->never())->method('createFullBackup');
        $this->app->instance(BackupService::class, $backupService);

        $outcome = $this->service()->backup([$site->site_id], User::factory()->create());

        $this->assertSame(0, $outcome['queued']);
        $this->assertSame(1, $outcome['skipped']);
        $this->assertSame('skipped', $outcome['results'][0]['status']);
    }

    public function test_counts_a_backup_that_did_not_finish_as_failed(): void
    {
        $site = Site::factory()->create();
        $backupService = $this->createMock(BackupService::class);
        $backupService->method('createFullBackup')->willReturn(new Backup(['status' => 'failed']));
        $this->app->instance(BackupService::class, $backupService);

        $outcome = $this->service()->backup([$site->site_id], $this->admin());

        $this->assertSame(0, $outcome['queued']);
        $this->assertSame(1, $outcome['failed']);
        $this->assertSame('failed', $outcome['results'][0]['status']);
    }

    public function test_keeps_going_when_a_backup_call_throws(): void
    {
        $site = Site::factory()->create();
        $backupService = $this->createMock(BackupService::class);
        $backupService->method('createFullBackup')->willThrowException(new \RuntimeException('daemon down'));
        $this->app->instance(BackupService::class, $backupService);

        $outcome = $this->service()->backup([$site->site_id], $this->admin());

        $this->assertSame(0, $outcome['queued']);
        $this->assertSame(1, $outcome['failed']);
    }

    public function test_ignores_an_empty_selection(): void
    {
        $backupService = $this->createMock(BackupService::class);
        $backupService->expects($this->never())->method('createFullBackup');
        $this->app->instance(BackupService::class, $backupService);

        $outcome = $this->service()->backup(['', ''], $this->admin());

        $this->assertSame(0, $outcome['queued']);
        $this->assertSame([], $outcome['results']);
    }

    private function service(): BulkBackupService
    {
        return app(BulkBackupService::class);
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('Super Admin');
    }

    private function captureBackups(): void
    {
        $backupService = $this->createMock(BackupService::class);
        $backupService->method('createFullBackup')->willReturnCallback(
            function (Site $site): Backup {
                $this->backedUp[] = (string) $site->site_id;

                return new Backup(['status' => 'completed']);
            }
        );
        $this->app->instance(BackupService::class, $backupService);
    }
}
