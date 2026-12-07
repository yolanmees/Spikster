<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\SiteTable;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BulkHttpsRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_bulk_https_redirect_turns_redirect_on_for_selected_sites(): void
    {
        $first = Site::factory()->create(['https_redirect' => false]);
        $second = Site::factory()->create(['https_redirect' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('setHttpsRedirect')
            ->with($this->isType('string'), true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->assertSee('Set HTTPS redirect')
            ->set('bulkHttpsRedirect', 'on')
            ->call('bulkApplyHttpsRedirect')
            ->assertSet('selectedSites', [])
            ->assertSee('Enabled HTTPS redirect for 2 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'https_redirect' => true]);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'https_redirect' => true]);
    }

    public function test_bulk_https_redirect_turns_redirect_off_for_selected_site(): void
    {
        $site = Site::factory()->create(['https_redirect' => true]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttpsRedirect')
            ->with($site->username, false)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkHttpsRedirect', 'off')
            ->call('bulkApplyHttpsRedirect')
            ->assertSee('Disabled HTTPS redirect for 1 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'https_redirect' => false]);
    }

    public function test_bulk_https_redirect_skips_panel_sites_sites_already_in_state_and_sites_without_rights(): void
    {
        $panel = Site::factory()->panel()->create(['https_redirect' => false]);
        $already = Site::factory()->create(['https_redirect' => true]);
        $site = Site::factory()->create(['https_redirect' => false]);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHttpsRedirect');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $already->site_id, $site->site_id])
            ->set('bulkHttpsRedirect', 'on')
            ->call('bulkApplyHttpsRedirect')
            ->assertSee('Enabled HTTPS redirect for 0 sites. Skipped 3.');
    }

    public function test_bulk_https_redirect_reports_failed_daemon_change(): void
    {
        $site = Site::factory()->create(['https_redirect' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('setHttpsRedirect')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkHttpsRedirect', 'on')
            ->call('bulkApplyHttpsRedirect')
            ->assertSee('Enabled HTTPS redirect for 0 sites. Failed 1.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'https_redirect' => false]);
    }

    public function test_bulk_https_redirect_requires_a_state_choice(): void
    {
        $site = Site::factory()->create(['https_redirect' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHttpsRedirect');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkApplyHttpsRedirect')
            ->assertSee('Choose an HTTPS redirect state first.');
    }
}
