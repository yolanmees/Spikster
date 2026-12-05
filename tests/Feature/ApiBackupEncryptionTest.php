<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiBackupEncryptionTest extends TestCase
{
    public function test_api_can_create_an_encrypted_backup_with_a_password(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $site = Site::factory()->create();
        $path = '/home/spikster/backups/'.$site->site_id.'/backup.tar.gz';
        $encPath = $path.'.enc';

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(function (string $action) use ($path, $encPath) {
            return $action === 'backup.encrypt'
                ? ['success' => true, 'output' => $encPath]
                : ['success' => true, 'output' => $path];
        });
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken)
            ->postJson("/api/sites/{$site->site_id}/backups/full", [
                'encrypt' => true,
                'password' => 'a-strong-backup-password',
            ])
            ->assertStatus(202)
            ->assertJsonPath('backup.is_encrypted', true)
            ->assertJsonPath('backup.encryption_method', 'aes-256-gcm');
    }

    public function test_api_rejects_a_short_encryption_password(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $site = Site::factory()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken)
            ->postJson("/api/sites/{$site->site_id}/backups/full", [
                'encrypt' => true,
                'password' => 'short',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }
}
