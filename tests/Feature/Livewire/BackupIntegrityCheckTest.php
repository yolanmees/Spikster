<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Backup\BackupsTable;
use App\Models\Backup;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BackupIntegrityCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_valid_checksum_shows_success(): void
    {
        $site = Site::factory()->create();
        $backup = $this->makeBackup($site, str_repeat('a', 64));
        $this->mockChecksum(str_repeat('a', 64));
        $this->actingAs($this->userWithRole('Super Admin'));

        Livewire::test(BackupsTable::class, ['site' => $site])
            ->call('checkIntegrity', $backup->id)
            ->assertSet('integrityOk', true)
            ->assertSet('integrityMessage', 'Backup integrity is valid.')
            ->assertSee('Backup integrity is valid.');
    }

    public function test_changed_checksum_shows_failure(): void
    {
        $site = Site::factory()->create();
        $backup = $this->makeBackup($site, str_repeat('a', 64));
        $this->mockChecksum(str_repeat('b', 64));
        $this->actingAs($this->userWithRole('Super Admin'));

        Livewire::test(BackupsTable::class, ['site' => $site])
            ->call('checkIntegrity', $backup->id)
            ->assertSet('integrityOk', false)
            ->assertSet('integrityMessage', 'Backup integrity check failed. Do not restore this backup.');
    }

    public function test_backup_without_checksum_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create();
        $backup = $this->makeBackup($site, null);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('checkBackupChecksum');
        $this->app->instance(DaemonService::class, $daemon);
        $this->actingAs($this->userWithRole('Super Admin'));

        Livewire::test(BackupsTable::class, ['site' => $site])
            ->call('checkIntegrity', $backup->id)
            ->assertSet('integrityMessage', 'This backup has no saved checksum.');
    }

    public function test_backup_from_another_site_cannot_be_checked(): void
    {
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $backup = $this->makeBackup($other, str_repeat('a', 64));
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('checkBackupChecksum');
        $this->app->instance(DaemonService::class, $daemon);
        $this->actingAs($this->userWithRole('Super Admin'));

        Livewire::test(BackupsTable::class, ['site' => $site])
            ->call('checkIntegrity', $backup->id)
            ->assertSet('integrityMessage', 'Only a finished backup from this site can be checked.');
    }

    public function test_check_is_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $backup = $this->makeBackup($site, str_repeat('a', 64));
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('checkBackupChecksum');
        $this->app->instance(DaemonService::class, $daemon);
        $this->actingAs(User::factory()->create());

        Livewire::test(BackupsTable::class, ['site' => $site])
            ->call('checkIntegrity', $backup->id)
            ->assertForbidden();
    }

    private function makeBackup(Site $site, ?string $checksum): Backup
    {
        return Backup::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server->server_id,
            'type' => 'full',
            'filename' => 'backup.tar.gz',
            'filepath' => '/home/spikster/backups/'.$site->site_id.'/backup.tar.gz',
            'status' => 'completed',
            'storage_location' => 'local',
            'checksum' => $checksum,
        ]);
    }

    private function mockChecksum(string $output): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('checkBackupChecksum')
            ->with($this->callback(fn (string $path) => str_starts_with($path, '/home/spikster/backups/')))
            ->willReturn(['success' => true, 'output' => $output]);
        $this->app->instance(DaemonService::class, $daemon);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }
}
