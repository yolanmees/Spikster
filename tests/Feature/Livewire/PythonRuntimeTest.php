<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\PythonRuntime;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PythonRuntimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_shows_saved_runtime(): void
    {
        $site = Site::factory()->create([
            'python_script' => 'server.py',
            'python_port' => 8200,
            'python_status' => true,
        ]);

        Livewire::test(PythonRuntime::class, ['siteId' => $site->site_id])
            ->assertSet('script', 'server.py')
            ->assertSet('port', 8200)
            ->assertSee('Status: running');
    }

    public function test_start_shows_daemon_output(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runPythonApp')
            ->with($site->username, 'start', 'app.py', 8100)
            ->willReturn(['success' => true, 'output' => 'app started']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PythonRuntime::class, ['siteId' => $site->site_id])
            ->set('script', 'app.py')
            ->set('port', 8100)
            ->call('start')
            ->assertSee('Python app started.')
            ->assertSee('app started');

        $this->assertTrue($site->fresh()->python_status);
    }

    public function test_stop_clears_running_state(): void
    {
        $site = Site::factory()->create(['python_status' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runPythonApp')
            ->with($site->username, 'stop', '', 8000)
            ->willReturn(['success' => true, 'output' => 'app stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PythonRuntime::class, ['siteId' => $site->site_id])
            ->call('stop')
            ->assertSee('Python app stopped.');

        $this->assertFalse($site->fresh()->python_status);
    }

    public function test_failed_run_shows_the_error(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runPythonApp')->willReturn(['success' => false, 'output' => 'gunicorn: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PythonRuntime::class, ['siteId' => $site->site_id])
            ->set('script', 'app.py')
            ->call('start')
            ->assertSee('Python app start failed.')
            ->assertSee('gunicorn: not found');
    }

    public function test_unsafe_script_never_reaches_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runPythonApp');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PythonRuntime::class, ['siteId' => $site->site_id])
            ->set('script', "app.py'; id; #")
            ->call('start')
            ->assertSee('Invalid Python script name');
    }
}
