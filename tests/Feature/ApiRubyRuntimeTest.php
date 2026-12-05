<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiRubyRuntimeTest extends TestCase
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
            'ruby_script' => 'config.ru',
            'ruby_port' => 9200,
            'ruby_status' => true,
        ]);

        $this->getJson("/api/sites/{$site->site_id}/ruby-runtime", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('script', 'config.ru')
            ->assertJsonPath('port', 9200)
            ->assertJsonPath('running', true);
    }

    public function test_start_saves_runtime_through_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runRubyApp')
            ->with($site->username, 'start', 'server.rb', 9300)
            ->willReturn(['success' => true, 'output' => 'started']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ruby-runtime", [
            'action' => 'start',
            'script' => 'server.rb',
            'port' => 9300,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('script', 'server.rb')
            ->assertJsonPath('port', 9300)
            ->assertJsonPath('running', true);

        $this->assertSame('server.rb', $site->fresh()->ruby_script);
    }

    public function test_stop_clears_running_state(): void
    {
        $site = Site::factory()->create([
            'ruby_script' => 'config.ru',
            'ruby_port' => 9200,
            'ruby_status' => true,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runRubyApp')
            ->with($site->username, 'stop', 'config.ru', 9200)
            ->willReturn(['success' => true, 'output' => 'stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ruby-runtime", [
            'action' => 'stop',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('running', false);

        $this->assertFalse($site->fresh()->ruby_status);
    }

    public function test_unsafe_script_is_rejected_without_calling_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runRubyApp');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ruby-runtime", [
            'action' => 'start',
            'script' => '../config.ru',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_unknown_action_is_rejected(): void
    {
        $site = Site::factory()->create();

        $this->postJson("/api/sites/{$site->site_id}/ruby-runtime", [
            'action' => 'restart',
        ], $this->headers)
            ->assertStatus(422);
    }

    public function test_daemon_failure_returns_error_and_keeps_state(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runRubyApp')->willReturn(['success' => false, 'output' => 'puma: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/ruby-runtime", [
            'action' => 'start',
            'script' => 'config.ru',
        ], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertFalse($site->fresh()->ruby_status);
    }
}
