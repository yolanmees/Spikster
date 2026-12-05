<?php

namespace Tests\Feature;

use App\Livewire\Settings\AlertThresholds;
use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\User;
use App\Services\AlertThresholdService;
use App\Services\MonitoringService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AlertThresholdsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_defaults_come_from_monitoring_config(): void
    {
        config()->set('monitoring.thresholds.cpu.warning', 55);

        $values = app(AlertThresholdService::class)->values();

        $this->assertSame(55, $values['cpu_warning']);
        $this->assertSame(90, $values['cpu_critical']);
    }

    public function test_panel_saves_thresholds_and_monitoring_uses_them(): void
    {
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(AlertThresholds::class)
            ->set('cpuWarning', 20)
            ->set('cpuCritical', 90)
            ->call('save')
            ->assertSet('cpuWarning', 20);

        $values = app(AlertThresholdService::class)->values();
        $this->assertSame(20, $values['cpu_warning']);

        $server = Server::factory()->create();
        ServerMetric::factory()->create([
            'server_id' => $server->id,
            'cpu_percent' => 25,
            'memory_percent' => 40,
            'disk_percent' => 50,
            'measured_at' => now(),
        ]);

        $health = app(MonitoringService::class)->checkServerHealth($server);
        $this->assertSame('warning', $health['status']);
    }

    public function test_warning_must_be_below_critical(): void
    {
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(AlertThresholds::class)
            ->set('cpuWarning', 95)
            ->set('cpuCritical', 90)
            ->call('save')
            ->assertHasErrors('cpuWarning');

        $this->assertSame(70, app(AlertThresholdService::class)->values()['cpu_warning']);
    }

    public function test_save_is_denied_without_settings_permission(): void
    {
        $user = User::factory()->create()->assignRole('Customer');
        $this->actingAs($user);

        Livewire::test(AlertThresholds::class)
            ->call('save')
            ->assertForbidden();
    }

    public function test_monitoring_settings_page_shows_the_form(): void
    {
        $user = User::factory()->create()->assignRole('Super Admin');

        $this->actingAs($user)
            ->get(route('settings.section', ['section' => 'monitoring']))
            ->assertOk()
            ->assertSee('Alert thresholds')
            ->assertSee('Save thresholds');
    }
}
