<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiHttpProtocolsTest extends TestCase
{
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttp2')->willReturn(true);
        $daemon->method('setHttp3')->willReturn(true);
        $daemon->method('nginxSupportsQuic')->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);
    }

    public function test_show_returns_protocol_flags(): void
    {
        $site = Site::factory()->create(['http2' => true, 'http3' => false]);

        $this->getJson("/api/sites/{$site->site_id}/http-protocols", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('site_id', $site->site_id)
            ->assertJsonPath('http2', true)
            ->assertJsonPath('http3', false)
            ->assertJsonPath('quic_supported', true);
    }

    public function test_show_reports_missing_quic_support(): void
    {
        $site = Site::factory()->create(['http3' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('nginxSupportsQuic')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/http-protocols", $this->headers)
            ->assertOk()
            ->assertJsonPath('quic_supported', false);
    }

    public function test_update_saves_both_flags_through_daemon(): void
    {
        $site = Site::factory()->create(['http2' => false, 'http3' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttp2')
            ->with($site->username, true)
            ->willReturn(true);
        $daemon->expects($this->once())
            ->method('setHttp3')
            ->with($site->username, false)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/http-protocols", [
            'http2' => true,
            'http3' => false,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('http2', true)
            ->assertJsonPath('http3', false);

        $fresh = $site->fresh();
        $this->assertTrue((bool) $fresh->http2);
        $this->assertFalse((bool) $fresh->http3);
    }

    public function test_update_can_change_one_flag_only(): void
    {
        $site = Site::factory()->create(['http2' => true, 'http3' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHttp2');
        $daemon->expects($this->once())
            ->method('setHttp3')
            ->with($site->username, true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/http-protocols", [
            'http3' => true,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('http2', true)
            ->assertJsonPath('http3', true);

        $this->assertTrue((bool) $site->fresh()->http3);
    }

    public function test_update_requires_at_least_one_flag(): void
    {
        $site = Site::factory()->create();

        $this->putJson("/api/sites/{$site->site_id}/http-protocols", [], $this->headers)
            ->assertStatus(422);
    }

    public function test_update_rejects_non_boolean_flag(): void
    {
        $site = Site::factory()->create();

        $this->putJson("/api/sites/{$site->site_id}/http-protocols", [
            'http2' => 'yes please',
        ], $this->headers)->assertStatus(422);
    }

    public function test_update_reports_daemon_failure_and_keeps_state(): void
    {
        $site = Site::factory()->create(['http2' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttp2')
            ->with($site->username, true)
            ->willReturn(false);
        $daemon->expects($this->never())->method('setHttp3');
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/http-protocols", [
            'http2' => true,
        ], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('http2', false);

        $this->assertFalse((bool) $site->fresh()->http2);
    }

    public function test_user_without_permission_is_denied(): void
    {
        $site = Site::factory()->create();
        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->getJson("/api/sites/{$site->site_id}/http-protocols", $headers)->assertForbidden();
        $this->putJson("/api/sites/{$site->site_id}/http-protocols", [
            'http2' => true,
        ], $headers)->assertForbidden();
    }

    public function test_missing_site_returns_not_found(): void
    {
        $this->getJson('/api/sites/site_missing/http-protocols', $this->headers)
            ->assertNotFound();
    }
}
