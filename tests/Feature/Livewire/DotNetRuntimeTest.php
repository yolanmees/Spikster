<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\DotnetRuntime;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DotNetRuntimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_shows_saved_runtime(): void
    {
        $site = Site::factory()->create([
            'dotnet_script' => 'server.dll',
            'dotnet_port' => 5200,
            'dotnet_status' => true,
        ]);

        Livewire::test(DotnetRuntime::class, ['siteId' => $site->site_id])
            ->assertSet('script', 'server.dll')
            ->assertSet('port', 5200)
            ->assertSee('Status: running');
    }

    public function test_start_shows_daemon_output(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runDotNetApp')
            ->with($site->username, 'start', 'app.dll', 5100)
            ->willReturn(['success' => true, 'output' => 'app started']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DotnetRuntime::class, ['siteId' => $site->site_id])
            ->set('script', 'app.dll')
            ->set('port', 5100)
            ->call('start')
            ->assertSee('.NET app started.')
            ->assertSee('app started');

        $this->assertTrue($site->fresh()->dotnet_status);
    }

    public function test_stop_clears_running_state(): void
    {
        $site = Site::factory()->create(['dotnet_status' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runDotNetApp')
            ->with($site->username, 'stop', '', 5080)
            ->willReturn(['success' => true, 'output' => 'app stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DotnetRuntime::class, ['siteId' => $site->site_id])
            ->call('stop')
            ->assertSee('.NET app stopped.');

        $this->assertFalse($site->fresh()->dotnet_status);
    }

    public function test_failed_run_shows_the_error(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runDotNetApp')->willReturn(['success' => false, 'output' => 'dotnet: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DotnetRuntime::class, ['siteId' => $site->site_id])
            ->set('script', 'app.dll')
            ->call('start')
            ->assertSee('.NET app start failed.')
            ->assertSee('dotnet: not found');
    }

    public function test_unsafe_script_never_reaches_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runDotNetApp');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DotnetRuntime::class, ['siteId' => $site->site_id])
            ->set('script', "app.dll'; id; #")
            ->call('start')
            ->assertSee('Invalid .NET script name');
    }
}
