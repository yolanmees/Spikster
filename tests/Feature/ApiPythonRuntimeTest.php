<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiPythonRuntimeTest extends TestCase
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
            'python_script' => 'app.py',
            'python_port' => 8100,
            'python_status' => true,
        ]);

        $this->getJson("/api/sites/{$site->site_id}/python-runtime", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('script', 'app.py')
            ->assertJsonPath('port', 8100)
            ->assertJsonPath('running', true);
    }

    public function test_start_saves_runtime_through_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runPythonApp')
            ->with($site->username, 'start', 'server.py', 8200)
            ->willReturn(['success' => true, 'output' => 'started']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/python-runtime", [
            'action' => 'start',
            'script' => 'server.py',
            'port' => 8200,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('script', 'server.py')
            ->assertJsonPath('port', 8200)
            ->assertJsonPath('running', true);

        $this->assertSame('server.py', $site->fresh()->python_script);
    }

    public function test_stop_clears_running_state(): void
    {
        $site = Site::factory()->create([
            'python_script' => 'app.py',
            'python_port' => 8100,
            'python_status' => true,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runPythonApp')
            ->with($site->username, 'stop', 'app.py', 8100)
            ->willReturn(['success' => true, 'output' => 'stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/python-runtime", [
            'action' => 'stop',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('running', false);

        $this->assertFalse($site->fresh()->python_status);
    }

    public function test_unsafe_script_is_rejected_without_calling_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runPythonApp');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/python-runtime", [
            'action' => 'start',
            'script' => '../app.py',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_unknown_action_is_rejected(): void
    {
        $site = Site::factory()->create();

        $this->postJson("/api/sites/{$site->site_id}/python-runtime", [
            'action' => 'restart',
        ], $this->headers)
            ->assertStatus(422);
    }

    public function test_daemon_failure_returns_error_and_keeps_state(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runPythonApp')->willReturn(['success' => false, 'output' => 'gunicorn: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/python-runtime", [
            'action' => 'start',
            'script' => 'app.py',
        ], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertFalse($site->fresh()->python_status);
    }
}
