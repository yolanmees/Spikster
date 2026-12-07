<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\MaintenanceMode;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_enables_maintenance_for_site(): void
    {
        $site = Site::factory()->create(['maintenance_mode' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMaintenanceMode')
            ->with($site->username, true, [])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MaintenanceMode::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.maintenance_mode', true)
            ->assertSee('Maintenance mode enabled.');
    }

    public function test_toggle_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['maintenance_mode' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMaintenanceMode')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MaintenanceMode::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.maintenance_mode', false)
            ->assertSee('Could not update maintenance mode.');
    }
}
