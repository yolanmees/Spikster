<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiPreferredDomainTest extends TestCase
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

    public function test_show_returns_mode_and_host(): void
    {
        $site = Site::factory()->create([
            'domain' => 'example.com',
            'canonical_mode' => 'www',
        ]);

        $this->getJson("/api/sites/{$site->site_id}/preferred-domain", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mode', 'www')
            ->assertJsonPath('host', 'www.example.com');
    }

    public function test_show_returns_null_without_preference(): void
    {
        $site = Site::factory()->create(['canonical_mode' => null]);

        $this->getJson("/api/sites/{$site->site_id}/preferred-domain", $this->headers)
            ->assertOk()
            ->assertJsonPath('mode', null)
            ->assertJsonPath('host', null);
    }

    public function test_update_saves_preference_through_daemon(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'canonical_mode' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCanonicalHost')
            ->with($site->username, 'example.com')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/preferred-domain", [
            'mode' => 'bare',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mode', 'bare')
            ->assertJsonPath('host', 'example.com');

        $this->assertSame('bare', $site->fresh()->canonical_mode);
    }

    public function test_update_can_reset_preference(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'canonical_mode' => 'bare']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCanonicalHost')
            ->with($site->username, '')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/preferred-domain", [
            'mode' => null,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('mode', null)
            ->assertJsonPath('host', null);

        $this->assertNull($site->fresh()->canonical_mode);
    }

    public function test_update_rejects_unknown_mode_without_calling_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setCanonicalHost');
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/preferred-domain", [
            'mode' => 'other',
        ], $this->headers)->assertStatus(422);
    }

    public function test_update_reports_daemon_failure_and_keeps_state(): void
    {
        $site = Site::factory()->create(['canonical_mode' => 'bare']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setCanonicalHost')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/preferred-domain", [
            'mode' => 'www',
        ], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertSame('bare', $site->fresh()->canonical_mode);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create(['domain' => 'panel.example.com']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setCanonicalHost');
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/preferred-domain", [
            'mode' => 'www',
        ], $this->headers)->assertStatus(422);
    }

    public function test_user_without_permission_is_denied(): void
    {
        $site = Site::factory()->create();
        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->getJson("/api/sites/{$site->site_id}/preferred-domain", $headers)->assertForbidden();
        $this->putJson("/api/sites/{$site->site_id}/preferred-domain", [
            'mode' => 'www',
        ], $headers)->assertForbidden();
    }

    public function test_missing_site_returns_not_found(): void
    {
        $this->getJson('/api/sites/site_missing/preferred-domain', $this->headers)
            ->assertNotFound();
    }
}
