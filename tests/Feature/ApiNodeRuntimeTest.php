<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiNodeRuntimeTest extends TestCase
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

    public function test_show_returns_runtime_state(): void
    {
        $site = Site::factory()->create([
            'node_script' => 'app.js',
            'node_port' => 3100,
            'node_status' => true,
        ]);

        $this->getJson("/api/sites/{$site->site_id}/node-runtime", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('script', 'app.js')
            ->assertJsonPath('port', 3100)
            ->assertJsonPath('running', true);
    }

    public function test_start_saves_runtime_through_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runNodeApp')
            ->with($site->username, 'start', 'server.mjs', 3200)
            ->willReturn(['success' => true, 'output' => 'started']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/node-runtime", [
            'action' => 'start',
            'script' => 'server.mjs',
            'port' => 3200,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('script', 'server.mjs')
            ->assertJsonPath('port', 3200)
            ->assertJsonPath('running', true);

        $this->assertSame('server.mjs', $site->fresh()->node_script);
    }

    public function test_stop_clears_running_state(): void
    {
        $site = Site::factory()->create([
            'node_script' => 'app.js',
            'node_port' => 3100,
            'node_status' => true,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runNodeApp')
            ->with($site->username, 'stop', 'app.js', 3100)
            ->willReturn(['success' => true, 'output' => 'stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/node-runtime", [
            'action' => 'stop',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('running', false);

        $this->assertFalse($site->fresh()->node_status);
    }

    public function test_unsafe_script_is_rejected_without_calling_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runNodeApp');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/node-runtime", [
            'action' => 'start',
            'script' => '../app.js',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_unknown_action_is_rejected(): void
    {
        $site = Site::factory()->create();

        $this->postJson("/api/sites/{$site->site_id}/node-runtime", [
            'action' => 'restart',
        ], $this->headers)
            ->assertStatus(422);
    }

    public function test_daemon_failure_returns_error_and_keeps_state(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runNodeApp')->willReturn(['success' => false, 'output' => 'pm2: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/node-runtime", [
            'action' => 'start',
            'script' => 'app.js',
        ], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertFalse($site->fresh()->node_status);
    }
}
