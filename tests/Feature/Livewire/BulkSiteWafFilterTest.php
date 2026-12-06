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

class BulkSiteWafFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_bulk_request_filter_updates_selected_sites(): void
    {
        $first = Site::factory()->create(['waf_blocked_ips' => null]);
        $second = Site::factory()->create(['waf_blocked_ips' => null]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->exactly(2))
            ->method('setSiteWafFilter')
            ->with(
                $this->isType('string'),
                ['203.0.113.7', '10.0.0.0/8']
            )
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->assertSee('Set request filter')
            ->set('bulkWafIps', "203.0.113.7\n10.1.2.3/8\n")
            ->call('bulkApplyWafFilter')
            ->assertSet('selectedSites', [])
            ->assertSet('bulkWafIps', '')
            ->assertSee('Updated the request filter for 2 sites.');

        $expected = ['203.0.113.7', '10.0.0.0/8'];
        $this->assertDatabaseHas('sites', ['site_id' => $first->site_id, 'waf_blocked_ips' => json_encode($expected)]);
        $this->assertDatabaseHas('sites', ['site_id' => $second->site_id, 'waf_blocked_ips' => json_encode($expected)]);
    }

    public function test_bulk_request_filter_clears_selected_sites(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['203.0.113.7']]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSiteWafFilter')
            ->with($site->username, [])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkWafIps', 'ignored')
            ->call('bulkClearWafFilter')
            ->assertSee('Cleared the request filter for 1 sites.');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'waf_blocked_ips' => '[]']);
    }

    public function test_bulk_request_filter_rejects_an_invalid_ip(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => null]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setSiteWafFilter');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkWafIps', '203.0.113.7; deny all;')
            ->call('bulkApplyWafFilter')
            ->assertSee('Invalid IP address: 203.0.113.7; deny all;');

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'waf_blocked_ips' => null]);
    }

    public function test_bulk_request_filter_skips_panel_already_set_and_sites_without_rights(): void
    {
        $panel = Site::factory()->panel()->create(['waf_blocked_ips' => null]);
        $already = Site::factory()->create(['waf_blocked_ips' => ['203.0.113.7']]);
        $site = Site::factory()->create(['waf_blocked_ips' => null]);
        $this->actingAs(User::factory()->create());

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setSiteWafFilter');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$panel->site_id, $already->site_id, $site->site_id])
            ->set('bulkWafIps', '203.0.113.7')
            ->call('bulkApplyWafFilter')
            ->assertSee('Updated the request filter for 0 sites. Skipped 3.');
    }

    public function test_bulk_request_filter_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['198.51.100.2']]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('setSiteWafFilter')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->set('bulkWafIps', '203.0.113.7')
            ->call('bulkApplyWafFilter')
            ->assertSee('Updated the request filter for 0 sites. Failed 1.');

        $this->assertDatabaseHas('sites', [
            'site_id' => $site->site_id,
            'waf_blocked_ips' => json_encode(['198.51.100.2']),
        ]);
    }
}
