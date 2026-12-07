<?php

namespace Tests\Unit;

use App\Models\Server;
use App\Services\RemoteBackupTransferService;

class RemoteBackupTransferServiceTest extends UnitTestCase
{
    public function test_only_accepts_managed_backup_paths(): void
    {
        $service = new RemoteBackupTransferService;

        $this->assertTrue($service->isAllowedPath('/home/spikster/backups/site_1/full.tar.gz'));
        $this->assertTrue($service->isAllowedPath('/home/spikster/backups/site_1/20261207-full.enc.tar.gz'));
        $this->assertFalse($service->isAllowedPath('/tmp/backup.tar.gz'));
        $this->assertFalse($service->isAllowedPath('/home/spikster/backups/../etc/backup.tar.gz'));
        $this->assertFalse($service->isAllowedPath('/home/spikster/backups/site_1/full.json'));
    }

    public function test_only_accepts_generated_target_paths(): void
    {
        $service = new RemoteBackupTransferService;

        $this->assertTrue($service->isManagedTargetPath('/tmp/spikster-restore-11111111-1111-1111-1111-111111111111.tar.gz'));
        $this->assertFalse($service->isManagedTargetPath('/tmp/backup.tar.gz'));
        $this->assertFalse($service->isManagedTargetPath('/home/spikster/backups/site_1/full.tar.gz'));
    }

    public function test_rejects_an_unsafe_source_path_before_connecting(): void
    {
        $service = new RemoteBackupTransferService;

        $this->expectException(\RuntimeException::class);

        $service->copy(
            $this->createMock(Server::class),
            '/etc/passwd',
            $this->createMock(Server::class),
            '/tmp/spikster-restore-11111111-1111-1111-1111-111111111111.tar.gz'
        );
    }
}
