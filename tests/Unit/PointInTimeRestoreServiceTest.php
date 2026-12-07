<?php

namespace Tests\Unit;

use App\Models\Backup;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use App\Services\PointInTimeRestoreService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;

class PointInTimeRestoreServiceTest extends UnitTestCase
{
    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_preview_picks_the_newest_backup_before_the_chosen_time(): void
    {
        $site = Site::factory()->create();
        $target = $this->target();
        $this->makeBackup($site, $target->copy()->subHours(3)->toDateTimeString());
        $chosen = $this->makeBackup($site, $target->copy()->subHour()->toDateTimeString());
        $this->makeBackup($site, $target->copy()->addHour()->toDateTimeString());

        $preview = $this->service()->preview($this->admin(), $site, $target);

        $this->assertSame('ready', $preview['status']);
        $this->assertSame((string) $chosen->id, $preview['backup_id']);
        $this->assertStringContainsString($chosen->completed_at->format('H:i'), $preview['backup_at']);
    }

    public function test_preview_rejects_a_future_time_and_an_empty_window(): void
    {
        $site = Site::factory()->create();
        $target = $this->target();
        $this->makeBackup($site, $target->copy()->subHour()->toDateTimeString());

        $future = $this->service()->preview($this->admin(), $site, $target->copy()->addDay());
        $empty = $this->service()->preview($this->admin(), $site, $target->copy()->subDay());

        $this->assertSame('blocked', $future['status']);
        $this->assertSame('none', $empty['status']);
        $this->assertSame('', $empty['backup_id']);
    }

    public function test_preview_rejects_a_panel_site_and_a_user_without_access(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->forServer($server)->create();
        $panel = Site::factory()->forServer($server)->panel()->create();
        $target = $this->target();

        $this->assertSame('blocked', $this->service()->preview($this->admin(), $panel, $target)['status']);
        $this->assertSame('blocked', $this->service()->preview(User::factory()->create(), $site, $target)['status']);
    }

    public function test_preview_shows_the_exact_log_replay_target(): void
    {
        $site = Site::factory()->create();
        $target = $this->target();
        $this->makeBackup($site, $target->copy()->subHour()->toDateTimeString());

        $preview = $this->service()->preview($this->admin(), $site, $target, true);

        $this->assertSame('ready', $preview['status']);
        $this->assertSame($target->format('Y-m-d H:i:s'), $preview['replay_to']);
        $this->assertStringContainsString('exact second', $preview['reason']);
    }

    public function test_preview_rejects_log_replay_at_the_backup_moment(): void
    {
        $site = Site::factory()->create();
        $moment = $this->target();
        $this->makeBackup($site, $moment->toDateTimeString());

        $preview = $this->service()->preview($this->admin(), $site, $moment, true);

        $this->assertSame('blocked', $preview['status']);
        $this->assertSame('', $preview['replay_to']);
    }

    public function test_restore_queues_a_database_only_restore(): void
    {
        $site = Site::factory()->create();
        $target = $this->target();
        $this->makeBackup($site, $target->copy()->subHour()->toDateTimeString());
        $this->captureRestoreParams();

        $queued = $this->service()->restore($this->admin(), $site, $target);

        $this->assertTrue($queued);
        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($site->username, $this->restoreParams[0]['username']);
        $this->assertSame($site->username, $this->restoreParams[0]['db_name']);
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
        $this->assertSame('false', $this->restoreParams[0]['restore_files']);
    }

    public function test_restore_sends_the_exact_replay_window_to_the_daemon(): void
    {
        $site = Site::factory()->create();
        $target = $this->target();
        $moment = $target->copy()->subHour();
        $this->makeBackup($site, $moment->toDateTimeString());
        $this->captureRestoreParams();

        $queued = $this->service()->restore($this->admin(), $site, $target, '', true);

        $this->assertTrue($queued);
        $this->assertCount(1, $this->restoreParams);
        $this->assertSame($moment->format('Y-m-d H:i:s'), $this->restoreParams[0]['replay_from']);
        $this->assertSame($target->format('Y-m-d H:i:s'), $this->restoreParams[0]['replay_to']);
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
        $this->assertSame('false', $this->restoreParams[0]['restore_files']);
    }

    public function test_restore_refuses_a_bad_time_or_a_files_only_backup(): void
    {
        $site = Site::factory()->create();
        $target = $this->target();
        $this->makeBackup($site, $target->copy()->subHour()->toDateTimeString());
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        $filesOnlySite = Site::factory()->create();
        $this->makeBackup($filesOnlySite, $target->copy()->subMinute()->toDateTimeString(), false);
        $this->assertFalse($this->service()->restore($this->admin(), $site, $target->copy()->addDay()));
        $this->assertFalse($this->service()->restore($this->admin(), $site, $target->copy()->subDay()));
        $this->assertFalse($this->service()->restore($this->admin(), $filesOnlySite, $target));
        $this->assertFalse($this->service()->restore(User::factory()->create(), $site, $target));
    }

    private function service(): PointInTimeRestoreService
    {
        return app(PointInTimeRestoreService::class);
    }

    private function target(): Carbon
    {
        return now()->subHours(2)->startOfSecond();
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('Super Admin');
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

    private function makeBackup(Site $site, string $completedAt, bool $includesDatabase = true): Backup
    {
        $path = tempnam(sys_get_temp_dir(), 'spikster-point-in-time-').'.tar.gz';
        file_put_contents($path, 'backup contents');

        return Backup::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server->server_id,
            'type' => 'full',
            'filename' => 'backup.tar.gz',
            'filepath' => $path,
            'status' => 'completed',
            'storage_location' => 'local',
            'includes_database' => $includesDatabase,
            'includes_files' => true,
            'is_encrypted' => false,
            'checksum' => hash_file('sha256', $path),
            'created_at' => $completedAt,
            'updated_at' => $completedAt,
            'completed_at' => $completedAt,
        ]);
    }
}
