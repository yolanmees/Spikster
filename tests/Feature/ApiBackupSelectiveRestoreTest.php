<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiBackupSelectiveRestoreTest extends TestCase
{
    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_api_can_restore_the_database_only(): void
    {
        [$user, $site] = $this->siteFor();
        $backup = $this->makeBackup($site);
        $this->captureRestoreParams();

        $this->withHeader('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken)
            ->postJson("/api/sites/{$site->site_id}/backups/{$backup->id}/restore", [
                'restore_database' => true,
                'restore_files' => false,
            ])
            ->assertStatus(202);

        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
        $this->assertSame('false', $this->restoreParams[0]['restore_files']);
    }

    public function test_api_rejects_a_restore_without_any_part(): void
    {
        [$user, $site] = $this->siteFor();
        $backup = $this->makeBackup($site);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $this->withHeader('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken)
            ->postJson("/api/sites/{$site->site_id}/backups/{$backup->id}/restore", [
                'restore_database' => false,
                'restore_files' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Pick files or the database to restore');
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

    /** @return array{User, Site} */
    private function siteFor(): array
    {
        $user = User::factory()->create()->assignRole('Super Admin');
        $site = Site::factory()->create();

        return [$user, $site];
    }

    private function makeBackup(Site $site): Backup
    {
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
