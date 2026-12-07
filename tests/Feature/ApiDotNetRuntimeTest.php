<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiDotNetRuntimeTest extends TestCase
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
            'dotnet_script' => 'app.dll',
            'dotnet_port' => 5100,
            'dotnet_status' => true,
        ]);

        $this->getJson("/api/sites/{$site->site_id}/dotnet-runtime", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('script', 'app.dll')
            ->assertJsonPath('port', 5100)
            ->assertJsonPath('running', true);
    }

    public function test_start_saves_runtime_through_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runDotNetApp')
            ->with($site->username, 'start', 'server.dll', 5200)
            ->willReturn(['success' => true, 'output' => 'started']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/dotnet-runtime", [
            'action' => 'start',
            'script' => 'server.dll',
            'port' => 5200,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('script', 'server.dll')
            ->assertJsonPath('port', 5200)
            ->assertJsonPath('running', true);

        $this->assertSame('server.dll', $site->fresh()->dotnet_script);
    }

    public function test_stop_clears_running_state(): void
    {
        $site = Site::factory()->create([
            'dotnet_script' => 'app.dll',
            'dotnet_port' => 5100,
            'dotnet_status' => true,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runDotNetApp')
            ->with($site->username, 'stop', 'app.dll', 5100)
            ->willReturn(['success' => true, 'output' => 'stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/dotnet-runtime", [
            'action' => 'stop',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('running', false);

        $this->assertFalse($site->fresh()->dotnet_status);
    }

    public function test_unsafe_script_is_rejected_without_calling_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runDotNetApp');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/dotnet-runtime", [
            'action' => 'start',
            'script' => '../app.dll',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_unknown_action_is_rejected(): void
    {
        $site = Site::factory()->create();

        $this->postJson("/api/sites/{$site->site_id}/dotnet-runtime", [
            'action' => 'restart',
        ], $this->headers)
            ->assertStatus(422);
    }

    public function test_daemon_failure_returns_error_and_keeps_state(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runDotNetApp')->willReturn(['success' => false, 'output' => 'dotnet: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/dotnet-runtime", [
            'action' => 'start',
            'script' => 'app.dll',
        ], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertFalse($site->fresh()->dotnet_status);
    }
}
