<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Backup\RestoreAllSites;
use App\Models\Backup;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RestoreAllSitesPanelTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, string>> */
    private array $restoreParams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_panel_previews_sites_and_queues_all_after_confirmation(): void
    {
        $this->makeBackup(Site::factory()->create(['domain' => 'first.test']));
        $this->makeBackup(Site::factory()->create(['domain' => 'second.test']));
        $this->captureRestoreParams();
        $this->actingAs($this->admin());

        Livewire::test(RestoreAllSites::class)
            ->assertSee('first.test')
            ->assertSee('second.test')
            ->set('confirmed', true)
            ->call('restoreAll')
            ->assertSee('Queued restore for 2 sites. Skipped 0.')
            ->assertSet('confirmed', false);

        $this->assertCount(2, $this->restoreParams);
    }

    public function test_confirmation_is_required(): void
    {
        $this->makeBackup(Site::factory()->create());
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);
        $this->actingAs($this->admin());

        Livewire::test(RestoreAllSites::class)
            ->call('restoreAll')
            ->assertSee('Tick the confirmation box first.');
    }

    public function test_panel_can_restore_the_database_only(): void
    {
        $this->makeBackup(Site::factory()->create());
        $this->captureRestoreParams();
        $this->actingAs($this->admin());

        Livewire::test(RestoreAllSites::class)
            ->set('restoreFiles', false)
            ->set('confirmed', true)
            ->call('restoreAll')
            ->assertSee('Queued restore for 1 sites. Skipped 0.');

        $this->assertSame('false', $this->restoreParams[0]['restore_files']);
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
    }

    public function test_panel_shows_why_a_site_was_skipped(): void
    {
        Site::factory()->create(['domain' => 'empty.test']);
        $this->actingAs($this->admin());

        Livewire::test(RestoreAllSites::class)
            ->assertSee('empty.test')
            ->assertSee('No finished backup');
    }

    public function test_panel_denies_users_without_backup_permission(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(RestoreAllSites::class)->assertForbidden();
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

    private function makeBackup(Site $site): Backup
    {
        $path = tempnam(sys_get_temp_dir(), 'spikster-restore-all-').'.tar.gz';
        file_put_contents($path, 'backup contents');

        return Backup::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server->server_id,
            'type' => 'full',
            'filename' => 'backup.tar.gz',
            'filepath' => $path,
            'status' => 'completed',
            'storage_location' => 'local',
            'includes_database' => true,
            'includes_files' => true,
            'is_encrypted' => false,
            'checksum' => hash_file('sha256', $path),
        ]);
    }
}
