<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiSiteWafTest extends TestCase
{
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_show_returns_saved_filter(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['203.0.113.7', '10.0.0.0/8']]);

        $this->getJson("/api/sites/{$site->site_id}/waf-filter", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('blocked_ips', ['203.0.113.7', '10.0.0.0/8']);
    }

    public function test_update_saves_filter_through_daemon(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSiteWafFilter')
            ->with($site->username, ['203.0.113.7'])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/waf-filter", [
            'ips' => ['203.0.113.7'],
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('blocked_ips', ['203.0.113.7']);

        $this->assertSame(['203.0.113.7'], $site->fresh()->waf_blocked_ips);
    }

    public function test_update_can_clear_filter(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['203.0.113.7']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSiteWafFilter')
            ->with($site->username, [])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/waf-filter", [
            'ips' => [],
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('blocked_ips', []);

        $this->assertSame([], $site->fresh()->waf_blocked_ips);
    }

    public function test_update_rejects_invalid_ip_without_calling_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setSiteWafFilter');
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/waf-filter", [
            'ips' => ['not an ip'],
        ], $this->headers)->assertStatus(422);
    }

    public function test_update_reports_daemon_failure_and_keeps_state(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['198.51.100.2']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setSiteWafFilter')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/waf-filter", [
            'ips' => ['203.0.113.7'],
        ], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertSame(['198.51.100.2'], $site->fresh()->waf_blocked_ips);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setSiteWafFilter');
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/waf-filter", [
            'ips' => ['203.0.113.7'],
        ], $this->headers)->assertStatus(422);
    }
}
