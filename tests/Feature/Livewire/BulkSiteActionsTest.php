<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\SiteTable;
use App\Models\Site;
use App\Models\User;
use App\Services\BulkBackupService;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BulkSiteActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_bulk_suspend_updates_selected_sites(): void
    {
        $first = Site::factory()->create(['suspended' => false]);
        $second = Site::factory()->create(['suspended' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('setSuspended')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->call('bulkSuspend')
            ->assertSet('selectedSites', [])
            ->assertSee('Suspended 2 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'suspended' => true]);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'suspended' => true]);
    }

    public function test_bulk_reactivate_updates_selected_sites(): void
    {
        $first = Site::factory()->create(['suspended' => true]);
        $second = Site::factory()->create(['suspended' => true]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('setSuspended')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->call('bulkReactivate')
            ->assertSet('selectedSites', [])
            ->assertSee('Reactivated 2 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'suspended' => false]);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'suspended' => false]);
    }

    public function test_bulk_action_skips_panel_and_sites_already_in_the_state(): void
    {
        $target = Site::factory()->create(['suspended' => false]);
        $already = Site::factory()->create(['suspended' => true]);
        $panel = Site::factory()->panel()->create(['suspended' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSuspended')
            ->with($target->username, true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$target->site_id, $already->site_id, $panel->site_id])
            ->call('bulkSuspend')
            ->assertSee('Suspended 1 sites. Skipped 2.');

        $this->assertDatabaseHas('sites', ['site_id' => $panel->site_id, 'suspended' => false]);
    }

    public function test_bulk_action_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['suspended' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setSuspended')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkSuspend')
            ->assertSee('Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'suspended' => false]);
    }

    public function test_bulk_action_skips_sites_without_permission(): void
    {
        $site = Site::factory()->create(['suspended' => false]);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setSuspended');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkSuspend')
            ->assertSee('Suspended 0 sites. Skipped 1.');
    }

    public function test_bulk_backup_queues_backups_for_selected_sites(): void
    {
        $first = Site::factory()->create();
        $second = Site::factory()->create();

        $service = $this->createMock(BulkBackupService::class);
        $service->expects($this->once())
            ->method('backup')
            ->with($this->callback(fn (array $ids): bool => count($ids) === 2), $this->isInstanceOf(User::class))
            ->willReturn(['results' => [], 'queued' => 2, 'skipped' => 0, 'failed' => 0]);
        $this->app->instance(BulkBackupService::class, $service);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->call('bulkBackup')
            ->assertSet('selectedSites', [])
            ->assertSee('Queued backups for 2 sites.');
    }

    public function test_bulk_backup_reports_skipped_and_failed_sites(): void
    {
        $site = Site::factory()->create();

        $service = $this->createMock(BulkBackupService::class);
        $service->method('backup')
            ->willReturn(['results' => [], 'queued' => 1, 'skipped' => 1, 'failed' => 1]);
        $this->app->instance(BulkBackupService::class, $service);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkBackup')
            ->assertSee('Queued backups for 1 sites. Skipped 1. Failed 1.');
    }

    public function test_select_all_toggles_sites_on_the_current_page(): void
    {
        $site = Site::factory()->create();

        Livewire::test(SiteTable::class)
            ->call('toggleSelectAll')
            ->assertSet('selectedSites', [$site->site_id])
            ->call('toggleSelectAll')
            ->assertSet('selectedSites', [])
            ->set('selectedSites', [$site->site_id])
            ->call('clearSelection')
            ->assertSet('selectedSites', []);
    }
}
