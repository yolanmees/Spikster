<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\NodeRuntime;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NodeRuntimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_shows_saved_runtime(): void
    {
        $site = Site::factory()->create([
            'node_script' => 'server.mjs',
            'node_port' => 3200,
            'node_status' => true,
        ]);

        Livewire::test(NodeRuntime::class, ['siteId' => $site->site_id])
            ->assertSet('script', 'server.mjs')
            ->assertSet('port', 3200)
            ->assertSee('Status: running');
    }

    public function test_start_shows_daemon_output(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runNodeApp')
            ->with($site->username, 'start', 'app.js', 3100)
            ->willReturn(['success' => true, 'output' => 'app started']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NodeRuntime::class, ['siteId' => $site->site_id])
            ->set('script', 'app.js')
            ->set('port', 3100)
            ->call('start')
            ->assertSee('Node app started.')
            ->assertSee('app started');

        $this->assertTrue($site->fresh()->node_status);
    }

    public function test_stop_clears_running_state(): void
    {
        $site = Site::factory()->create(['node_status' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runNodeApp')
            ->with($site->username, 'stop', '', 3000)
            ->willReturn(['success' => true, 'output' => 'app stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NodeRuntime::class, ['siteId' => $site->site_id])
            ->call('stop')
            ->assertSee('Node app stopped.');

        $this->assertFalse($site->fresh()->node_status);
    }

    public function test_failed_run_shows_the_error(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runNodeApp')->willReturn(['success' => false, 'output' => 'pm2: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NodeRuntime::class, ['siteId' => $site->site_id])
            ->set('script', 'app.js')
            ->call('start')
            ->assertSee('Node app start failed.')
            ->assertSee('pm2: not found');
    }

    public function test_unsafe_script_never_reaches_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runNodeApp');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NodeRuntime::class, ['siteId' => $site->site_id])
            ->set('script', "app.js'; id; #")
            ->call('start')
            ->assertSee('Invalid Node script name');
    }
}
