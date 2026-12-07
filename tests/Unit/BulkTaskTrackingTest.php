<?php

namespace Tests\Unit;

use App\Models\Backup;
use App\Models\LongTask;
use App\Models\Site;
use App\Models\User;
use App\Services\BackupService;
use App\Services\BulkBackupService;
use App\Services\BulkCertificateRenewalService;
use App\Services\CertificateRenewalService;
use App\Services\LongTaskService;
use Database\Seeders\RolesAndPermissionsSeeder;

class BulkTaskTrackingTest extends UnitTestCase
{
    /** @var array<int, string> */
    private array $backedUp = [];

    /** @var array<int, string> */
    private array $renewed = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->backedUp = [];
        $this->renewed = [];
    }

    public function test_bulk_backup_records_a_done_task_with_progress(): void
    {
        $first = Site::factory()->create();
        $second = Site::factory()->create();
        $user = $this->admin();
        $this->captureBackups();

        $outcome = app(BulkBackupService::class)->backup(
            [$first->site_id, $second->site_id],
            $user
        );

        $task = LongTask::findOrFail($outcome['task_id']);
        $this->assertSame('bulk_backup', $task->kind);
        $this->assertSame('done', $task->status);
        $this->assertSame(2, $task->total);
        $this->assertSame(2, $task->done);
        $this->assertSame((int) $user->getAuthIdentifier(), (int) $task->user_id);
        $this->assertSame(0, $outcome['cancelled']);
        $this->assertSame(2, $outcome['queued']);
    }

    public function test_cancel_stops_bulk_backup_after_the_current_site(): void
    {
        $sites = Site::factory()->count(3)->create();
        $user = $this->admin();
        $backupService = $this->createMock(BackupService::class);
        $backupService->method('createFullBackup')->willReturnCallback(
            function (Site $site) use ($user): Backup {
                $this->backedUp[] = (string) $site->site_id;

                if (count($this->backedUp) === 1) {
                    $tasks = app(LongTaskService::class);
                    $task = LongTask::query()->latest()->firstOrFail();
                    $this->assertTrue($tasks->cancel($task, $user));
                }

                return new Backup(['status' => 'completed']);
            }
        );
        $this->app->instance(BackupService::class, $backupService);

        $outcome = app(BulkBackupService::class)->backup(
            $sites->pluck('site_id')->all(),
            $user
        );

        $this->assertCount(1, $this->backedUp);
        $this->assertSame(2, $outcome['cancelled']);
        $this->assertSame(1, $outcome['queued']);
        $this->assertSame('cancelled', LongTask::findOrFail($outcome['task_id'])->status);
    }

    public function test_bulk_ssl_renewal_records_a_done_task_with_progress(): void
    {
        $first = Site::factory()->create();
        $second = Site::factory()->create();
        $user = $this->admin();
        $this->captureRenewals();

        $outcome = app(BulkCertificateRenewalService::class)->renew(
            [$first->site_id, $second->site_id],
            $user
        );

        $task = LongTask::findOrFail($outcome['task_id']);
        $this->assertSame('bulk_ssl_renewal', $task->kind);
        $this->assertSame('done', $task->status);
        $this->assertSame(2, $task->done);
        $this->assertSame(2, $outcome['renewed']);
    }

    public function test_cancel_stops_bulk_ssl_renewal_after_the_current_site(): void
    {
        $sites = Site::factory()->count(3)->create();
        $user = $this->admin();
        $renewal = $this->createMock(CertificateRenewalService::class);
        $renewal->method('renewCertificate')->willReturnCallback(
            function (Site $site) use ($user): bool {
                $this->renewed[] = (string) $site->site_id;

                if (count($this->renewed) === 1) {
                    $tasks = app(LongTaskService::class);
                    $task = LongTask::query()->latest()->firstOrFail();
                    $this->assertTrue($tasks->cancel($task, $user));
                }

                return true;
            }
        );
        $this->app->instance(CertificateRenewalService::class, $renewal);

        $outcome = app(BulkCertificateRenewalService::class)->renew(
            $sites->pluck('site_id')->all(),
            $user
        );

        $this->assertCount(1, $this->renewed);
        $this->assertSame(2, $outcome['cancelled']);
        $this->assertSame('cancelled', LongTask::findOrFail($outcome['task_id'])->status);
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

    private function captureRenewals(): void
    {
        $renewal = $this->createMock(CertificateRenewalService::class);
        $renewal->method('renewCertificate')->willReturnCallback(
            function (Site $site): bool {
                $this->renewed[] = (string) $site->site_id;

                return true;
            }
        );
        $this->app->instance(CertificateRenewalService::class, $renewal);
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('Super Admin');
    }
}
