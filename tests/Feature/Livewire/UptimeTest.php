<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\Uptime;
use App\Models\Server;
use App\Models\ServerMetric;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UptimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_shows_uptime_from_metrics(): void
    {
        $server = Server::factory()->create();

        ServerMetric::factory()->create([
            'server_id' => $server->id,
            'uptime_seconds' => 100,
            'measured_at' => now()->subMinutes(2),
        ]);
        ServerMetric::factory()->create([
            'server_id' => $server->id,
            'uptime_seconds' => 160,
            'measured_at' => now()->subMinute(),
        ]);

        Livewire::test(Uptime::class, ['server_id' => $server->server_id])
            ->assertSee('100.00%')
            ->assertSet('timeline.total_outages', 0)
            ->assertCount('timeline.points', 2)
            ->assertSee('Uptime timeline');
    }

    public function test_panel_counts_a_restart(): void
    {
        $server = Server::factory()->create();

        ServerMetric::factory()->create([
            'server_id' => $server->id,
            'uptime_seconds' => 100,
            'measured_at' => now()->subMinutes(2),
        ]);
        ServerMetric::factory()->create([
            'server_id' => $server->id,
            'uptime_seconds' => 160,
            'measured_at' => now()->subMinute(),
        ]);
        ServerMetric::factory()->create([
            'server_id' => $server->id,
            'uptime_seconds' => 20,
            'measured_at' => now(),
        ]);

        Livewire::test(Uptime::class, ['server_id' => $server->server_id])
            ->assertSet('timeline.total_outages', 1)
            ->assertCount('timeline.outages', 1)
            ->assertSee('Detected restarts');
    }

    public function test_panel_can_switch_to_30_days(): void
    {
        $server = Server::factory()->create();

        ServerMetric::factory()->create([
            'server_id' => $server->id,
            'uptime_seconds' => 500,
            'measured_at' => now()->subDays(10),
        ]);

        Livewire::test(Uptime::class, ['server_id' => $server->server_id])
            ->assertCount('timeline.points', 0)
            ->set('days', 30)
            ->assertSet('timeline.period_days', 30)
            ->assertCount('timeline.points', 1);
    }

    public function test_panel_handles_unknown_server(): void
    {
        Livewire::test(Uptime::class, ['server_id' => 'srv_missing'])
            ->assertCount('timeline.points', 0)
            ->assertSee('No uptime data yet for this period.');
    }
}
