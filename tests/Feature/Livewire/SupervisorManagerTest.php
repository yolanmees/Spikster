<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\SupervisorManager;
use App\Models\Site;
use App\Services\DaemonService;
use App\Services\SupervisorAutoRestartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SupervisorManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_updates_the_flag_and_shows_a_message(): void
    {
        $site = Site::factory()->create([
            'username' => 'webuser',
            'supervisor' => 'node app.js',
            'supervisor_auto_restart' => true,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSupervisorAutoRestart')
            ->with('webuser', 'node app.js', false)
            ->willReturn(['success' => true]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SupervisorManager::class, ['siteId' => $site->site_id])
            ->assertSet('autoRestart', true)
            ->call('toggleAutoRestart')
            ->assertSet('autoRestart', false)
            ->assertSee('Auto restart disabled.')
            ->assertSee('Auto restart crashed apps');

        $this->assertFalse($site->fresh()->supervisor_auto_restart);
    }

    public function test_toggle_keeps_the_flag_on_a_daemon_failure(): void
    {
        $site = Site::factory()->create([
            'supervisor' => 'node app.js',
            'supervisor_auto_restart' => true,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setSupervisorAutoRestart')->willReturn(['success' => false]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(SupervisorManager::class, ['siteId' => $site->site_id])
            ->call('toggleAutoRestart')
            ->assertSee('Auto restart update failed.');

        $this->assertTrue($site->fresh()->supervisor_auto_restart);
    }

    public function test_toggle_does_not_call_daemon_for_an_unsafe_command(): void
    {
        $site = Site::factory()->create([
            'supervisor' => 'node app.js; rm -rf /',
            'supervisor_auto_restart' => true,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setSupervisorAutoRestart');
        $this->app->instance(DaemonService::class, $daemon);
        $this->app->instance(SupervisorAutoRestartService::class, new SupervisorAutoRestartService($daemon));

        Livewire::test(SupervisorManager::class, ['siteId' => $site->site_id])
            ->call('toggleAutoRestart')
            ->assertSee('Invalid supervisor command.');
    }
}
