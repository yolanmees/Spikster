<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\SiteTable;
use App\Models\Site;
use App\Models\User;
use App\Services\BulkBackupService;
use App\Services\DaemonService;
use App\Services\PhpFpmReloadService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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
            ->willReturn(['results' => [], 'queued' => 2, 'skipped' => 0, 'failed' => 0, 'cancelled' => 0, 'task_id' => 1]);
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
            ->willReturn(['results' => [], 'queued' => 1, 'skipped' => 1, 'failed' => 1, 'cancelled' => 0, 'task_id' => 1]);
        $this->app->instance(BulkBackupService::class, $service);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkBackup')
            ->assertSee('Queued backups for 1 sites. Skipped 1. Failed 1.');
    }

    public function test_bulk_backup_shows_how_many_sites_were_cancelled(): void
    {
        $site = Site::factory()->create();

        $service = $this->createMock(BulkBackupService::class);
        $service->method('backup')->willReturn([
            'results' => [],
            'queued' => 1,
            'skipped' => 0,
            'failed' => 0,
            'cancelled' => 2,
            'task_id' => 42,
        ]);
        $this->app->instance(BulkBackupService::class, $service);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkBackup')
            ->assertSee('Queued backups for 1 sites. Cancelled 2.');
    }

    public function test_bulk_php_settings_updates_selected_sites(): void
    {
        $first = Site::factory()->create(['php_memory_limit' => '256M']);
        $second = Site::factory()->create(['php_memory_limit' => '256M']);
        $same = Site::factory()->create(['php_memory_limit' => '512M']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('updateSitePHPSettings')
            ->with(
                $this->isInstanceOf(Site::class),
                $this->callback(fn (array $values): bool => ($values['php_memory_limit'] ?? null) === '512M')
            )
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id, $same->site_id])
            ->set('bulkMemoryLimit', '512m')
            ->call('bulkApplyPhpSettings')
            ->assertSet('selectedSites', [])
            ->assertSee('Updated PHP memory limit for 2 sites. Skipped 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'php_memory_limit' => '512M']);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'php_memory_limit' => '512M']);
    }

    public function test_bulk_php_settings_rejects_invalid_value(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => '256M']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkMemoryLimit', '512M; deny all')
            ->call('bulkApplyPhpSettings')
            ->assertSee('Use a whole number, optionally followed by K, M or G.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php_memory_limit' => '256M']);
    }

    public function test_bulk_php_settings_keeps_old_value_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => '256M']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('updateSitePHPSettings')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkMemoryLimit', '512M')
            ->call('bulkApplyPhpSettings')
            ->assertSee('Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php_memory_limit' => '256M']);
    }

    public function test_bulk_php_settings_skips_panel_and_sites_without_rights(): void
    {
        $panel = Site::factory()->panel()->create(['php_memory_limit' => '256M']);
        $site = Site::factory()->create(['php_memory_limit' => '256M']);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $site->site_id])
            ->set('bulkMemoryLimit', '512M')
            ->call('bulkApplyPhpSettings')
            ->assertSee('Updated PHP memory limit for 0 sites. Skipped 2.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php_memory_limit' => '256M']);
    }

    public function test_bulk_php_version_updates_selected_sites(): void
    {
        $first = Site::factory()->create(['php' => '8.2']);
        $second = Site::factory()->create(['php' => '8.2']);
        $same = Site::factory()->create(['php' => '8.4']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('updateSitePHP')
            ->with($this->isType('string'), '8.2', '8.4')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id, $same->site_id])
            ->set('bulkPhpVersion', '8.4')
            ->call('bulkApplyPhpVersion')
            ->assertSet('selectedSites', [])
            ->assertSee('Updated PHP version for 2 sites. Skipped 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'php' => '8.4']);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'php' => '8.4']);
    }

    public function test_bulk_php_version_rejects_empty_and_invalid_values(): void
    {
        $site = Site::factory()->create(['php' => '8.2']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHP');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkPhpVersion', '')
            ->call('bulkApplyPhpVersion')
            ->assertSee('Choose a PHP version first.');

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkPhpVersion', '9.9')
            ->call('bulkApplyPhpVersion')
            ->assertSee('PHP version is not allowed.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php' => '8.2']);
    }

    public function test_bulk_php_version_keeps_old_version_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['php' => '8.2']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('updateSitePHP')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkPhpVersion', '8.4')
            ->call('bulkApplyPhpVersion')
            ->assertSee('Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php' => '8.2']);
    }

    public function test_bulk_php_version_skips_panel_and_sites_without_rights(): void
    {
        $panel = Site::factory()->panel()->create(['php' => '8.2']);
        $site = Site::factory()->create(['php' => '8.2']);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHP');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $site->site_id])
            ->set('bulkPhpVersion', '8.4')
            ->call('bulkApplyPhpVersion')
            ->assertSee('Updated PHP version for 0 sites. Skipped 2.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php' => '8.2']);
    }

    public function test_bulk_php_fpm_restart_restarts_selected_sites(): void
    {
        $first = Site::factory()->create();
        $second = Site::factory()->create();

        $service = $this->createMock(PhpFpmReloadService::class);
        $service->expects($this->exactly(2))
            ->method('reload')
            ->with($this->callback(fn (Model $site): bool => in_array($site->getKey(), [$first->getKey(), $second->getKey()], true)))
            ->willReturn(true);
        $this->app->instance(PhpFpmReloadService::class, $service);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->assertSee('Restart PHP FPM')
            ->call('bulkRestartPhpFpm')
            ->assertSet('selectedSites', [])
            ->assertSee('Restarted PHP FPM for 2 sites.');
    }

    public function test_bulk_php_fpm_restart_skips_panel_and_sites_without_rights(): void
    {
        $panel = Site::factory()->panel()->create();
        $site = Site::factory()->create();
        $this->actingAs(User::factory()->create());

        $service = $this->createMock(PhpFpmReloadService::class);
        $service->expects($this->never())->method('reload');
        $this->app->instance(PhpFpmReloadService::class, $service);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $site->site_id])
            ->call('bulkRestartPhpFpm')
            ->assertSee('Restarted PHP FPM for 0 sites. Skipped 2.');
    }

    public function test_bulk_php_fpm_restart_reports_daemon_failure(): void
    {
        $site = Site::factory()->create();

        $service = $this->createMock(PhpFpmReloadService::class);
        $service->expects($this->once())->method('reload')->willReturn(false);
        $this->app->instance(PhpFpmReloadService::class, $service);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkRestartPhpFpm')
            ->assertSee('Restarted PHP FPM for 0 sites. Failed 1.');
    }

    public function test_bulk_php_fpm_restart_keeps_going_after_a_service_error(): void
    {
        $first = Site::factory()->create();
        $second = Site::factory()->create();

        $service = $this->createMock(PhpFpmReloadService::class);
        $service->expects($this->exactly(2))
            ->method('reload')
            ->willReturnCallback(static function (Model $site) use ($first): bool {
                if ($site->getKey() === $first->getKey()) {
                    throw new \RuntimeException('daemon offline');
                }

                return true;
            });
        $this->app->instance(PhpFpmReloadService::class, $service);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->call('bulkRestartPhpFpm')
            ->assertSee('Restarted PHP FPM for 1 sites. Failed 1.');
    }

    public function test_bulk_opcache_turns_opcache_on_for_selected_sites(): void
    {
        $first = Site::factory()->create(['opcache_enabled' => false]);
        $second = Site::factory()->create(['opcache_enabled' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('setOpcache')
            ->with(
                $this->isType('string'),
                $this->isType('string'),
                true
            )
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->assertSee('Set OPcache')
            ->set('bulkOpcache', '1')
            ->call('bulkApplyOpcache')
            ->assertSet('selectedSites', [])
            ->assertSee('Set OPcache on for 2 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'opcache_enabled' => true]);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'opcache_enabled' => true]);
    }

    public function test_bulk_opcache_turns_opcache_off_for_selected_sites(): void
    {
        $site = Site::factory()->create(['opcache_enabled' => true]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setOpcache')
            ->with(
                $this->isType('string'),
                $this->isType('string'),
                false
            )
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkOpcache', '0')
            ->call('bulkApplyOpcache')
            ->assertSee('Set OPcache off for 1 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'opcache_enabled' => false]);
    }

    public function test_bulk_opcache_skips_panel_sites_and_sites_without_rights(): void
    {
        $panel = Site::factory()->panel()->create(['opcache_enabled' => false]);
        $same = Site::factory()->create(['opcache_enabled' => true]);
        $site = Site::factory()->create(['opcache_enabled' => false]);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setOpcache');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $same->site_id, $site->site_id])
            ->set('bulkOpcache', '1')
            ->call('bulkApplyOpcache')
            ->assertSee('Set OPcache on for 0 sites. Skipped 3.');
    }

    public function test_bulk_opcache_reports_failed_daemon_change(): void
    {
        $site = Site::factory()->create(['opcache_enabled' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('setOpcache')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkOpcache', '1')
            ->call('bulkApplyOpcache')
            ->assertSee('Set OPcache on for 0 sites. Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'opcache_enabled' => false]);
    }

    public function test_bulk_opcache_keeps_going_after_a_service_error(): void
    {
        $first = Site::factory()->create(['opcache_enabled' => false]);
        $second = Site::factory()->create(['opcache_enabled' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('setOpcache')
            ->willReturnCallback(static function (string $username) use ($first): bool {
                if ($username === $first->username) {
                    throw new \RuntimeException('daemon offline');
                }

                return true;
            });
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->set('bulkOpcache', '1')
            ->call('bulkApplyOpcache')
            ->assertSee('Set OPcache on for 1 sites. Failed 1.');
    }

    public function test_bulk_opcache_requires_a_state_choice(): void
    {
        $site = Site::factory()->create(['opcache_enabled' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setOpcache');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkApplyOpcache')
            ->assertSee('Choose an OPcache state first.');
    }

    public function test_bulk_execution_time_updates_selected_sites(): void
    {
        $first = Site::factory()->create(['php_max_execution_time' => '30']);
        $second = Site::factory()->create(['php_max_execution_time' => '30']);
        $same = Site::factory()->create(['php_max_execution_time' => '60']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('updateSitePHPSettings')
            ->with(
                $this->isInstanceOf(Site::class),
                $this->callback(fn (array $values): bool => ($values['php_max_execution_time'] ?? null) === '60')
            )
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id, $same->site_id])
            ->set('bulkExecutionTime', '60')
            ->call('bulkApplyExecutionTime')
            ->assertSet('selectedSites', [])
            ->assertSee('Updated PHP execution time for 2 sites. Skipped 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'php_max_execution_time' => '60']);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'php_max_execution_time' => '60']);
    }

    public function test_bulk_execution_time_rejects_invalid_and_too_short_values(): void
    {
        $site = Site::factory()->create(['php_max_execution_time' => '30']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkExecutionTime', '60; deny all')
            ->call('bulkApplyExecutionTime')
            ->assertSee('Use a whole number, optionally followed by K, M or G.');

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkExecutionTime', '5')
            ->call('bulkApplyExecutionTime')
            ->assertSee('Execution time must be at least 10 seconds.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php_max_execution_time' => '30']);
    }

    public function test_bulk_execution_time_requires_a_value(): void
    {
        $site = Site::factory()->create(['php_max_execution_time' => '30']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkExecutionTime', '')
            ->call('bulkApplyExecutionTime')
            ->assertSee('Enter an execution time first.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php_max_execution_time' => '30']);
    }

    public function test_bulk_execution_time_keeps_old_value_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['php_max_execution_time' => '30']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('updateSitePHPSettings')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkExecutionTime', '120')
            ->call('bulkApplyExecutionTime')
            ->assertSee('Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php_max_execution_time' => '30']);
    }

    public function test_bulk_execution_time_skips_panel_and_sites_without_rights(): void
    {
        $panel = Site::factory()->panel()->create(['php_max_execution_time' => '30']);
        $site = Site::factory()->create(['php_max_execution_time' => '30']);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $site->site_id])
            ->set('bulkExecutionTime', '120')
            ->call('bulkApplyExecutionTime')
            ->assertSee('Updated PHP execution time for 0 sites. Skipped 2.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php_max_execution_time' => '30']);
    }

    /**
     * @return array<string, array{field: string, property: string, method: string, start: string, value: string, input: string, label: string, message: string, error: string}>
     */
    public static function sizedPhpSettingCases(): array
    {
        return [
            'upload size' => [[
                'field' => 'php_upload_max_filesize',
                'property' => 'bulkUploadMaxFileSize',
                'method' => 'bulkApplyUploadMaxFileSize',
                'start' => '2M',
                'value' => '16m',
                'input' => '16M',
                'label' => 'upload size',
                'message' => 'PHP upload size',
                'error' => 'Use a whole number, optionally followed by K, M or G.',
            ]],
            'post size' => [[
                'field' => 'php_post_max_size',
                'property' => 'bulkPostMaxSize',
                'method' => 'bulkApplyPostMaxSize',
                'start' => '8M',
                'value' => '32m',
                'input' => '32M',
                'label' => 'post size',
                'message' => 'PHP post size',
                'error' => 'Use a whole number, optionally followed by K, M or G.',
            ]],
            'input vars' => [[
                'field' => 'php_max_input_vars',
                'property' => 'bulkMaxInputVars',
                'method' => 'bulkApplyMaxInputVars',
                'start' => '1000',
                'value' => '2000',
                'input' => '2000',
                'label' => 'input var limit',
                'message' => 'PHP input var limit',
                'error' => 'Max input vars must be at least 100.',
            ]],
        ];
    }

    /**
     * @param  array{field: string, property: string, method: string, start: string, value: string, input: string, label: string, message: string, error: string}  $case
     */
    #[DataProvider('sizedPhpSettingCases')]
    public function test_bulk_sized_php_setting_updates_selected_sites(array $case): void
    {
        $first = Site::factory()->create([$case['field'] => $case['start']]);
        $second = Site::factory()->create([$case['field'] => $case['start']]);
        $same = Site::factory()->create([$case['field'] => $case['input']]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('updateSitePHPSettings')
            ->with(
                $this->isInstanceOf(Site::class),
                $this->callback(fn (array $values): bool => ($values[$case['field']] ?? null) === $case['input'])
            )
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id, $same->site_id])
            ->set($case['property'], $case['value'])
            ->call($case['method'])
            ->assertSet('selectedSites', [])
            ->assertSee("Updated {$case['message']} for 2 sites. Skipped 1.");

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, $case['field'] => $case['input']]);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, $case['field'] => $case['input']]);
    }

    /**
     * @param  array{field: string, property: string, method: string, start: string, value: string, input: string, label: string, message: string, error: string}  $case
     */
    #[DataProvider('sizedPhpSettingCases')]
    public function test_bulk_sized_php_setting_rejects_invalid_value(array $case): void
    {
        $site = Site::factory()->create([$case['field'] => $case['start']]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set($case['property'], $case['field'] === 'php_max_input_vars' ? '50' : '512M; deny all')
            ->call($case['method'])
            ->assertSee($case['error']);

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, $case['field'] => $case['start']]);
    }

    /**
     * @param  array{field: string, property: string, method: string, start: string, value: string, input: string, label: string, message: string, error: string}  $case
     */
    #[DataProvider('sizedPhpSettingCases')]
    public function test_bulk_sized_php_setting_requires_a_value(array $case): void
    {
        $site = Site::factory()->create([$case['field'] => $case['start']]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set($case['property'], '')
            ->call($case['method'])
            ->assertSee("Enter a {$case['label']} first.");

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, $case['field'] => $case['start']]);
    }

    /**
     * @param  array{field: string, property: string, method: string, start: string, value: string, input: string, label: string, message: string, error: string}  $case
     */
    #[DataProvider('sizedPhpSettingCases')]
    public function test_bulk_sized_php_setting_keeps_old_value_when_daemon_fails(array $case): void
    {
        $site = Site::factory()->create([$case['field'] => $case['start']]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('updateSitePHPSettings')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set($case['property'], $case['input'])
            ->call($case['method'])
            ->assertSee('Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, $case['field'] => $case['start']]);
    }

    /**
     * @param  array{field: string, property: string, method: string, start: string, value: string, input: string, label: string, message: string, error: string}  $case
     */
    #[DataProvider('sizedPhpSettingCases')]
    public function test_bulk_sized_php_setting_skips_panel_and_sites_without_rights(array $case): void
    {
        $panel = Site::factory()->panel()->create([$case['field'] => $case['start']]);
        $site = Site::factory()->create([$case['field'] => $case['start']]);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $site->site_id])
            ->set($case['property'], $case['input'])
            ->call($case['method'])
            ->assertSee("Updated {$case['message']} for 0 sites. Skipped 2.");

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, $case['field'] => $case['start']]);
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

    public function test_bulk_queue_workers_starts_selected_sites(): void
    {
        $first = Site::factory()->create(['queue_status' => false]);
        $second = Site::factory()->create(['queue_status' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('runQueueWorker')
            ->with(
                $this->isType('string'),
                'start',
                'default',
                1
            )
            ->willReturn(['success' => true, 'output' => 'started']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->assertSee('Set queue workers')
            ->set('bulkQueueWorker', 'start')
            ->call('bulkApplyQueueWorkers')
            ->assertSet('selectedSites', [])
            ->assertSee('Started queue workers for 2 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'queue_status' => true]);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'queue_status' => true]);
    }

    public function test_bulk_queue_workers_stops_with_the_saved_queue_and_count(): void
    {
        $site = Site::factory()->create([
            'queue_name' => 'mail',
            'queue_processes' => 3,
            'queue_status' => true,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runQueueWorker')
            ->with($site->username, 'stop', 'mail', 3)
            ->willReturn(['success' => true, 'output' => 'stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkQueueWorker', 'stop')
            ->call('bulkApplyQueueWorkers')
            ->assertSee('Stopped queue workers for 1 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'queue_status' => false]);
    }

    public function test_bulk_queue_workers_skips_panel_sites_and_sites_already_in_state(): void
    {
        $panel = Site::factory()->panel()->create(['queue_status' => false]);
        $running = Site::factory()->create(['queue_status' => true]);
        $site = Site::factory()->create(['queue_status' => false]);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runQueueWorker');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $running->site_id, $site->site_id])
            ->set('bulkQueueWorker', 'start')
            ->call('bulkApplyQueueWorkers')
            ->assertSee('Started queue workers for 0 sites. Skipped 3.');
    }

    public function test_bulk_queue_workers_reports_failed_daemon_change(): void
    {
        $site = Site::factory()->create(['queue_status' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runQueueWorker')
            ->willReturn(['success' => false, 'output' => 'supervisor offline']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkQueueWorker', 'start')
            ->call('bulkApplyQueueWorkers')
            ->assertSee('Started queue workers for 0 sites. Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'queue_status' => false]);
    }

    public function test_bulk_queue_workers_requires_a_state_choice(): void
    {
        $site = Site::factory()->create(['queue_status' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runQueueWorker');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkApplyQueueWorkers')
            ->assertSee('Choose a queue worker state first.');
    }

    public function test_bulk_maintenance_turns_maintenance_on_for_selected_sites(): void
    {
        $first = Site::factory()->create(['maintenance_mode' => false]);
        $second = Site::factory()->create(['maintenance_mode' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('setMaintenanceMode')
            ->with(
                $this->isType('string'),
                true,
                $this->isType('array')
            )
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->assertSee('Set maintenance')
            ->set('bulkMaintenance', 'on')
            ->call('bulkApplyMaintenance')
            ->assertSet('selectedSites', [])
            ->assertSee('Enabled maintenance for 2 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'maintenance_mode' => true]);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'maintenance_mode' => true]);
    }

    public function test_bulk_maintenance_turns_maintenance_off_for_selected_sites(): void
    {
        $site = Site::factory()->create(['maintenance_mode' => true]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMaintenanceMode')
            ->with($site->username, false, $this->isType('array'))
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkMaintenance', 'off')
            ->call('bulkApplyMaintenance')
            ->assertSee('Disabled maintenance for 1 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'maintenance_mode' => false]);
    }

    public function test_bulk_maintenance_skips_panel_sites_and_sites_without_rights(): void
    {
        $panel = Site::factory()->panel()->create(['maintenance_mode' => false]);
        $already = Site::factory()->create(['maintenance_mode' => true]);
        $site = Site::factory()->create(['maintenance_mode' => false]);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMaintenanceMode');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $already->site_id, $site->site_id])
            ->set('bulkMaintenance', 'on')
            ->call('bulkApplyMaintenance')
            ->assertSee('Enabled maintenance for 0 sites. Skipped 3.');
    }

    public function test_bulk_maintenance_reports_failed_daemon_change(): void
    {
        $site = Site::factory()->create(['maintenance_mode' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('setMaintenanceMode')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkMaintenance', 'on')
            ->call('bulkApplyMaintenance')
            ->assertSee('Enabled maintenance for 0 sites. Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'maintenance_mode' => false]);
    }

    public function test_bulk_maintenance_requires_a_state_choice(): void
    {
        $site = Site::factory()->create(['maintenance_mode' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMaintenanceMode');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkApplyMaintenance')
            ->assertSee('Choose a maintenance state first.');
    }

    public function test_bulk_page_cache_sets_ttl_for_selected_sites(): void
    {
        $first = Site::factory()->create(['page_cache_ttl' => 0]);
        $second = Site::factory()->create(['page_cache_ttl' => 0]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('setPageCache')
            ->with($this->isType('string'), 300)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->assertSee('Set page cache')
            ->set('bulkPageCacheTtl', '300')
            ->call('bulkApplyPageCache')
            ->assertSet('selectedSites', [])
            ->assertSee('Set page cache to 300 seconds for 2 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'page_cache_ttl' => 300]);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'page_cache_ttl' => 300]);
    }

    public function test_bulk_page_cache_can_turn_the_cache_off(): void
    {
        $site = Site::factory()->create(['page_cache_ttl' => 300]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setPageCache')
            ->with($this->isType('string'), 0)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkPageCacheTtl', '0')
            ->call('bulkApplyPageCache')
            ->assertSee('Turned page cache off for 1 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'page_cache_ttl' => 0]);
    }

    public function test_bulk_page_cache_skips_panel_sites_and_sites_already_at_the_ttl(): void
    {
        $panel = Site::factory()->panel()->create(['page_cache_ttl' => 0]);
        $already = Site::factory()->create(['page_cache_ttl' => 300]);
        $site = Site::factory()->create(['page_cache_ttl' => 0]);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setPageCache');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $already->site_id, $site->site_id])
            ->set('bulkPageCacheTtl', '300')
            ->call('bulkApplyPageCache')
            ->assertSee('Set page cache to 300 seconds for 0 sites. Skipped 3.');
    }

    public function test_bulk_page_cache_reports_failed_daemon_change(): void
    {
        $site = Site::factory()->create(['page_cache_ttl' => 0]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('setPageCache')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkPageCacheTtl', '60')
            ->call('bulkApplyPageCache')
            ->assertSee('Set page cache to 60 seconds for 0 sites. Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'page_cache_ttl' => 0]);
    }

    public function test_bulk_page_cache_keeps_going_after_a_service_error(): void
    {
        $first = Site::factory()->create(['page_cache_ttl' => 0]);
        $second = Site::factory()->create(['page_cache_ttl' => 0]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('setPageCache')
            ->willReturnCallback(static function (string $username) use ($first): bool {
                if ($username === $first->username) {
                    throw new \RuntimeException('daemon offline');
                }

                return true;
            });
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->set('bulkPageCacheTtl', '300')
            ->call('bulkApplyPageCache')
            ->assertSee('Set page cache to 300 seconds for 1 sites. Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'page_cache_ttl' => 0]);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'page_cache_ttl' => 300]);
    }

    public function test_bulk_page_cache_requires_a_ttl_choice(): void
    {
        $site = Site::factory()->create(['page_cache_ttl' => 0]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setPageCache');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkApplyPageCache')
            ->assertSee('Choose a page cache TTL first.');
    }
}
