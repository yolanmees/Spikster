<?php

namespace Tests\Unit;

use App\Models\Backup;
use App\Models\Site;
use App\Services\BackupService;
use App\Services\DaemonService;

class BackupSelectiveRestoreTest extends UnitTestCase
{
    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    public function test_database_only_restore_reaches_the_daemon(): void
    {
        $backup = $this->completedBackup();
        $this->captureRestoreParams();

        $this->assertTrue(app(BackupService::class)->restoreBackup($backup, [
            'restore_database' => true,
            'restore_files' => false,
        ]));
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
        $this->assertSame('false', $this->restoreParams[0]['restore_files']);
    }

    public function test_files_only_restore_accepts_string_options(): void
    {
        $backup = $this->completedBackup();
        $this->captureRestoreParams();

        $this->assertTrue(app(BackupService::class)->restoreBackup($backup, [
            'restore_database' => 'false',
            'restore_files' => 'true',
        ]));
        $this->assertSame('false', $this->restoreParams[0]['restore_database']);
        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
    }

    public function test_restore_without_options_keeps_both_parts(): void
    {
        $backup = $this->completedBackup();
        $this->captureRestoreParams();

        $this->assertTrue(app(BackupService::class)->restoreBackup($backup));
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
    }

    public function test_empty_selection_never_reaches_the_daemon(): void
    {
        $backup = $this->completedBackup();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->assertFalse(app(BackupService::class)->restoreBackup($backup, [
            'restore_database' => false,
            'restore_files' => false,
        ]));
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

    private function completedBackup(): Backup
    {
        $site = Site::factory()->create();
        $path = tempnam(sys_get_temp_dir(), 'spikster-restore-').'.tar.gz';
        file_put_contents($path, 'backup contents');

        return Backup::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server->server_id,
            'type' => 'full',
            'filename' => 'backup.tar.gz',
            'filepath' => $path,
            'status' => 'completed',
            'storage_location' => 'local',
            'checksum' => hash_file('sha256', $path),
        ]);
    }
}
