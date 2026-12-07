<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\FailoverStatus;
use App\Services\FailoverWatchService;
use Livewire\Livewire;
use Tests\TestCase;

class FailoverStatusTest extends TestCase
{
    public function test_card_shows_a_lagging_replica(): void
    {
        $watch = $this->createMock(FailoverWatchService::class);
        $watch->expects($this->exactly(2))
            ->method('replicaHealth')
            ->willReturn([
                'replica' => [
                    'state' => 'lagging',
                    'healthy' => true,
                    'lag_seconds' => 120,
                    'last_error' => '',
                    'reason' => 'Replica is running but behind the source.',
                ],
                'checked_at' => '2026-12-07T16:00:00+00:00',
            ]);
        $this->app->instance(FailoverWatchService::class, $watch);

        Livewire::test(FailoverStatus::class)
            ->assertSee('Lagging')
            ->assertSee('120 seconds behind')
            ->assertSee('Replica is running but behind the source.')
            ->call('load')
            ->assertSee('Lagging');
    }

    public function test_card_shows_a_down_replica(): void
    {
        $watch = $this->createMock(FailoverWatchService::class);
        $watch->method('replicaHealth')->willReturn([
            'replica' => [
                'state' => 'down',
                'healthy' => false,
                'lag_seconds' => null,
                'last_error' => 'Connection refused',
                'reason' => 'Connection refused',
            ],
            'checked_at' => '2026-12-07T16:00:00+00:00',
        ]);
        $this->app->instance(FailoverWatchService::class, $watch);

        Livewire::test(FailoverStatus::class)
            ->assertSee('Down')
            ->assertSee('Connection refused')
            ->assertDontSeeHtml('120 seconds behind');
    }

    public function test_card_shows_a_drift_report(): void
    {
        $watch = $this->createMock(FailoverWatchService::class);
        $watch->method('replicaHealth')->willReturn([
            'replica' => [
                'state' => 'healthy',
                'healthy' => true,
                'lag_seconds' => 0,
                'last_error' => '',
                'reason' => 'Replica is running.',
            ],
            'checked_at' => '2026-12-07T16:00:00+00:00',
        ]);
        $watch->method('detectDrift')->willReturn([
            'baseline_found' => true,
            'changed' => true,
            'changes' => [
                ['field' => 'php', 'before' => '8.4', 'after' => '8.3'],
            ],
            'checked_at' => '2026-12-07T16:00:00+00:00',
        ]);
        $this->app->instance(FailoverWatchService::class, $watch);

        Livewire::test(FailoverStatus::class)
            ->call('checkDrift')
            ->assertSet('drift.changed', true)
            ->assertSee('php')
            ->assertSee('8.4')
            ->assertSee('8.3');
    }
}
