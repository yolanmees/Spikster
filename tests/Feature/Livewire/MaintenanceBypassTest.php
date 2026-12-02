<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\MaintenanceBypass;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MaintenanceBypassTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_ip_updates_daemon_and_list(): void
    {
        $site = Site::factory()->create([
            'maintenance_mode' => true,
            'maintenance_bypass_ips' => [],
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMaintenanceMode')
            ->with($site->username, true, ['203.0.113.10'])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MaintenanceBypass::class, ['site' => $site])
            ->set('newIp', '203.0.113.10')
            ->call('addIp')
            ->assertSet('ips', ['203.0.113.10'])
            ->assertSet('newIp', '')
            ->assertSee('IP added to the bypass list.');

        $this->assertEquals(['203.0.113.10'], $site->fresh()->maintenance_bypass_ips);
    }

    public function test_invalid_ip_is_rejected(): void
    {
        $site = Site::factory()->create(['maintenance_bypass_ips' => []]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMaintenanceMode');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MaintenanceBypass::class, ['site' => $site])
            ->set('newIp', 'not-an-ip')
            ->call('addIp')
            ->assertHasErrors('newIp')
            ->assertSet('ips', []);
    }

    public function test_duplicate_ip_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['maintenance_bypass_ips' => ['203.0.113.10']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMaintenanceMode');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MaintenanceBypass::class, ['site' => $site])
            ->set('newIp', '203.0.113.10')
            ->call('addIp')
            ->assertSet('ips', ['203.0.113.10'])
            ->assertSee('This IP is already in the list.');
    }

    public function test_remove_ip_updates_daemon_and_list(): void
    {
        $site = Site::factory()->create([
            'maintenance_mode' => false,
            'maintenance_bypass_ips' => ['203.0.113.10', '198.51.100.4'],
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMaintenanceMode')
            ->with($site->username, false, ['198.51.100.4'])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MaintenanceBypass::class, ['site' => $site])
            ->call('removeIp', '203.0.113.10')
            ->assertSet('ips', ['198.51.100.4'])
            ->assertSee('IP removed from the bypass list.');

        $this->assertEquals(['198.51.100.4'], $site->fresh()->maintenance_bypass_ips);
    }

    public function test_daemon_failure_keeps_old_list(): void
    {
        $site = Site::factory()->create(['maintenance_bypass_ips' => ['203.0.113.10']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMaintenanceMode')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MaintenanceBypass::class, ['site' => $site])
            ->set('newIp', '198.51.100.4')
            ->call('addIp')
            ->assertSet('ips', ['203.0.113.10'])
            ->assertSee('Could not update the bypass list.');

        $this->assertEquals(['203.0.113.10'], $site->fresh()->maintenance_bypass_ips);
    }
}
