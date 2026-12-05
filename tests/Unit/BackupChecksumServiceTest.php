<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\BackupService;
use App\Services\DaemonService;

class BackupChecksumServiceTest extends UnitTestCase
{
    public function test_full_backup_stores_checksum_from_daemon(): void
    {
        $site = Site::factory()->create();
        $path = '/home/spikster/backups/'.$site->site_id.'/backup.tar.gz';
        $checksum = str_repeat('a', 64);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => $path]);
        $daemon->expects($this->once())->method('checkBackupChecksum')
            ->with($path)->willReturn(['success' => true, 'output' => $checksum]);
        $this->app->instance(DaemonService::class, $daemon);

        $backup = app(BackupService::class)->createFullBackup($site);

        $this->assertSame($checksum, $backup->checksum);
        $this->assertSame($path, $backup->filepath);
        $this->assertSame('completed', $backup->status);
    }

    public function test_backup_still_completes_when_checksum_is_unavailable(): void
    {
        $site = Site::factory()->create();
        $path = '/home/spikster/backups/'.$site->site_id.'/backup.tar.gz';

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => $path]);
        $daemon->method('checkBackupChecksum')->willReturn(['success' => false, 'output' => '']);
        $this->app->instance(DaemonService::class, $daemon);

        $backup = app(BackupService::class)->createFullBackup($site);

        $this->assertNull($backup->checksum);
        $this->assertSame('completed', $backup->status);
    }
}
