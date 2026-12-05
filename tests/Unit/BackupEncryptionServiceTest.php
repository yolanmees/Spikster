<?php

namespace Tests\Unit;

use App\Models\Backup;
use App\Models\Site;
use App\Services\BackupService;
use App\Services\DaemonService;

class BackupEncryptionServiceTest extends UnitTestCase
{
    public function test_encrypted_backup_uses_the_daemon_and_stores_the_new_path(): void
    {
        $site = Site::factory()->create();
        $plainPath = '/home/spikster/backups/'.$site->site_id.'/backup.tar.gz';
        $encPath = $plainPath.'.enc';
        $checksum = str_repeat('a', 64);
        $password = 'a-strong-backup-password';

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(function (string $action, array $params) use ($plainPath, $encPath, $password) {
            if ($action === 'backup.create') {
                return ['success' => true, 'output' => $plainPath];
            }
            if ($action === 'backup.encrypt') {
                $this->assertSame($plainPath, $params['filepath']);
                $this->assertSame($password, $params['password']);

                return ['success' => true, 'output' => $encPath];
            }

            return ['success' => false, 'output' => ''];
        });
        $daemon->method('checkBackupChecksum')->with($encPath)
            ->willReturn(['success' => true, 'output' => $checksum]);
        $this->app->instance(DaemonService::class, $daemon);

        $backup = app(BackupService::class)->createFullBackup($site, [
            'encrypt' => true,
            'password' => $password,
        ]);

        $this->assertSame($encPath, $backup->filepath);
        $this->assertTrue($backup->is_encrypted);
        $this->assertSame('aes-256-gcm', $backup->encryption_method);
        $this->assertSame($checksum, $backup->checksum);
        $this->assertSame('completed', $backup->status);
    }

    public function test_plain_backup_does_not_call_the_encrypt_action(): void
    {
        $site = Site::factory()->create();
        $path = '/home/spikster/backups/'.$site->site_id.'/backup.tar.gz';

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(function (string $action) use ($path) {
            if ($action === 'backup.encrypt') {
                $this->fail('A plain backup must not call backup.encrypt.');
            }

            return ['success' => true, 'output' => $path];
        });
        $this->app->instance(DaemonService::class, $daemon);

        $backup = app(BackupService::class)->createFullBackup($site, ['encrypt' => true]);

        $this->assertFalse($backup->is_encrypted);
        $this->assertSame('completed', $backup->status);
    }

    public function test_failed_encryption_marks_the_backup_failed(): void
    {
        $site = Site::factory()->create();
        $path = '/home/spikster/backups/'.$site->site_id.'/backup.tar.gz';

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(function (string $action) use ($path) {
            return $action === 'backup.create'
                ? ['success' => true, 'output' => $path]
                : ['success' => false, 'output' => ''];
        });
        $this->app->instance(DaemonService::class, $daemon);

        $backup = app(BackupService::class)->createFullBackup($site, [
            'encrypt' => true,
            'password' => 'a-strong-backup-password',
        ]);

        $this->assertSame('failed', $backup->status);
        $this->assertSame('Backup encryption failed.', $backup->error_message);
        $this->assertFalse($backup->is_encrypted);
    }

    public function test_encrypted_backup_restore_needs_a_password(): void
    {
        $site = Site::factory()->create();
        $backup = $this->encryptedBackup($site);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->assertFalse(app(BackupService::class)->restoreBackup($backup));
    }

    public function test_encrypted_backup_restore_decrypts_before_restoring(): void
    {
        $site = Site::factory()->create();
        $backup = $this->encryptedBackup($site);
        $decPath = str_replace('.enc', '', (string) $backup->filepath);
        $password = 'a-strong-backup-password';

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(function (string $action, array $params) use ($backup, $decPath, $password) {
            if ($action === 'backup.decrypt') {
                $this->assertSame($backup->filepath, $params['filepath']);
                $this->assertSame($password, $params['password']);

                return ['success' => true, 'output' => $decPath];
            }
            if ($action === 'backup.restore') {
                $this->assertSame($decPath, $params['archive']);

                return ['success' => true, 'output' => ''];
            }

            return ['success' => false, 'output' => ''];
        });
        $this->app->instance(DaemonService::class, $daemon);

        $this->assertTrue(app(BackupService::class)->restoreBackup($backup, ['password' => $password]));
    }

    private function encryptedBackup(Site $site): Backup
    {
        $path = tempnam(sys_get_temp_dir(), 'spikster-enc-').'.enc';
        file_put_contents($path, 'backup contents');

        return Backup::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server->server_id,
            'type' => 'full',
            'filename' => 'backup.tar.gz.enc',
            'filepath' => $path,
            'is_encrypted' => true,
            'encryption_method' => 'aes-256-gcm',
            'status' => 'completed',
            'checksum' => hash_file('sha256', $path),
        ]);
    }
}
