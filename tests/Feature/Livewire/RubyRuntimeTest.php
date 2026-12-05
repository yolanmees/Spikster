<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\RubyRuntime;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RubyRuntimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_shows_saved_runtime(): void
    {
        $site = Site::factory()->create([
            'ruby_script' => 'server.rb',
            'ruby_port' => 9300,
            'ruby_status' => true,
        ]);

        Livewire::test(RubyRuntime::class, ['siteId' => $site->site_id])
            ->assertSet('script', 'server.rb')
            ->assertSet('port', 9300)
            ->assertSee('Status: running');
    }

    public function test_start_shows_daemon_output(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runRubyApp')
            ->with($site->username, 'start', 'config.ru', 9200)
            ->willReturn(['success' => true, 'output' => 'app started']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RubyRuntime::class, ['siteId' => $site->site_id])
            ->set('script', 'config.ru')
            ->set('port', 9200)
            ->call('start')
            ->assertSee('Ruby app started.')
            ->assertSee('app started');

        $this->assertTrue($site->fresh()->ruby_status);
    }

    public function test_stop_clears_running_state(): void
    {
        $site = Site::factory()->create(['ruby_status' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runRubyApp')
            ->with($site->username, 'stop', '', 9292)
            ->willReturn(['success' => true, 'output' => 'app stopped']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RubyRuntime::class, ['siteId' => $site->site_id])
            ->call('stop')
            ->assertSee('Ruby app stopped.');

        $this->assertFalse($site->fresh()->ruby_status);
    }

    public function test_failed_run_shows_the_error(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runRubyApp')->willReturn(['success' => false, 'output' => 'puma: not found']);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RubyRuntime::class, ['siteId' => $site->site_id])
            ->set('script', 'config.ru')
            ->call('start')
            ->assertSee('Ruby app start failed.')
            ->assertSee('puma: not found');
    }

    public function test_unsafe_script_never_reaches_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runRubyApp');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RubyRuntime::class, ['siteId' => $site->site_id])
            ->set('script', "config.ru'; id; #")
            ->call('start')
            ->assertSee('Invalid Ruby script name');
    }
}
