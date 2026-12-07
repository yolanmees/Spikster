<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Bandwidth;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BandwidthTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_shows_traffic_totals(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('siteBandwidth')
            ->with($site->username, 30)
            ->willReturn([
                'bytes_sent' => 1572864,
                'requests' => 12,
                'days' => 30,
                'available' => true,
            ]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Bandwidth::class, ['site' => $site])
            ->assertSee('1.5 MB')
            ->assertSee('12')
            ->assertSee('Last 30 days');
    }

    public function test_changing_period_loads_new_totals(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('siteBandwidth')
            ->willReturnCallback(fn (string $username, int $days) => [
                'bytes_sent' => 1024,
                'requests' => $days,
                'days' => $days,
                'available' => true,
            ]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Bandwidth::class, ['site' => $site])
            ->assertSet('stats.days', 30)
            ->set('days', 7)
            ->assertSet('stats.days', 7)
            ->assertSet('stats.requests', 7);
    }

    public function test_missing_log_shows_empty_state(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('siteBandwidth')->willReturn([
            'bytes_sent' => 0,
            'requests' => 0,
            'days' => 30,
            'available' => false,
        ]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Bandwidth::class, ['site' => $site])
            ->assertSee('No access log for this site yet.');
    }

    public function test_daemon_error_shows_a_message(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('siteBandwidth')->willThrowException(new \RuntimeException('socket gone'));
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Bandwidth::class, ['site' => $site])
            ->assertSee('Could not read the site access log.');
    }
}
