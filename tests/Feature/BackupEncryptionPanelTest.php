<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Tests\TestCase;

class BackupEncryptionPanelTest extends TestCase
{
    public function test_panel_can_create_an_encrypted_backup(): void
    {
        [$user, $site] = $this->siteFor();
        $plainPath = '/home/spikster/backups/'.$site->site_id.'/backup.tar.gz';
        $encPath = $plainPath.'.enc';
        $password = 'a-strong-backup-password';

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(function (string $action) use ($plainPath, $encPath) {
            if ($action === 'backup.create') {
                return ['success' => true, 'output' => $plainPath];
            }
            if ($action === 'backup.encrypt') {
                return ['success' => true, 'output' => $encPath];
            }

            return ['success' => false, 'output' => ''];
        });
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs($user)
            ->post(route('backups.encrypted.store', $site), ['password' => $password])
            ->assertRedirect();

        $this->assertDatabaseHas('backups', [
            'site_id' => $site->site_id,
            'is_encrypted' => 1,
            'encryption_method' => 'aes-256-gcm',
            'filepath' => $encPath,
        ]);
    }

    public function test_short_password_is_rejected_before_any_backup_is_created(): void
    {
        [$user, $site] = $this->siteFor();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs($user)
            ->post(route('backups.encrypted.store', $site), ['password' => 'short'])
            ->assertSessionHasErrors('password');
    }

    public function test_panel_can_restore_an_encrypted_backup_with_a_password(): void
    {
        [$user, $site] = $this->siteFor();
        $path = tempnam(sys_get_temp_dir(), 'spikster-panel-enc-').'.enc';
        file_put_contents($path, 'backup contents');
        $backup = Backup::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server->server_id,
            'type' => 'full',
            'filename' => 'backup.tar.gz.enc',
            'filepath' => $path,
            'is_encrypted' => true,
            'status' => 'completed',
            'checksum' => hash_file('sha256', $path),
        ]);
        $decPath = str_replace('.enc', '', $path);
        $password = 'a-strong-backup-password';

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(function (string $action, array $params) use ($path, $decPath, $password) {
            if ($action === 'backup.decrypt') {
                $this->assertSame($path, $params['filepath']);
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

        $this->actingAs($user)
            ->post(route('backups.encrypted.restore', [$site, $backup]), ['password' => $password])
            ->assertRedirect()
            ->assertSessionHas('success', 'Encrypted backup restore queued.');
    }

    /** @return array{User, Site} */
    private function siteFor(): array
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['server_id' => $server->id]);

        return [$user, $site];
    }
}
