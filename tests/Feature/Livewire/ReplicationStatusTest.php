<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Server\ReplicationStatus;
use App\Services\ReplicationStatusService;
use Livewire\Livewire;
use Tests\TestCase;

class ReplicationStatusTest extends TestCase
{
    public function test_card_shows_a_healthy_replica(): void
    {
        $service = $this->createMock(ReplicationStatusService::class);
        $service->method('status')->willReturn([
            'available' => true,
            'configured' => true,
            'healthy' => true,
            'io_running' => 'Yes',
            'sql_running' => 'Yes',
            'seconds_behind' => 4,
            'last_error' => '',
            'source_host' => 'db-primary.example.test',
        ]);
        $this->app->instance(ReplicationStatusService::class, $service);

        Livewire::test(ReplicationStatus::class)
            ->assertSee('Running')
            ->assertSee('db-primary.example.test')
            ->assertSee('4 seconds')
            ->assertDontSee('Problem');
    }

    public function test_card_shows_a_replica_error(): void
    {
        $service = $this->createMock(ReplicationStatusService::class);
        $service->method('status')->willReturn([
            'available' => true,
            'configured' => true,
            'healthy' => false,
            'io_running' => 'Connecting',
            'sql_running' => 'No',
            'seconds_behind' => null,
            'last_error' => 'Connection refused',
            'source_host' => '',
        ]);
        $this->app->instance(ReplicationStatusService::class, $service);

        Livewire::test(ReplicationStatus::class)
            ->assertSee('Problem')
            ->assertSee('Connecting')
            ->assertSee('Connection refused')
            ->assertSee('Unknown');
    }

    public function test_card_handles_no_replica_and_refresh(): void
    {
        $service = $this->createMock(ReplicationStatusService::class);
        $service->expects($this->exactly(2))
            ->method('status')
            ->willReturn([
                'available' => true,
                'configured' => false,
                'healthy' => false,
                'io_running' => '',
                'sql_running' => '',
                'seconds_behind' => null,
                'last_error' => '',
                'source_host' => '',
            ]);
        $this->app->instance(ReplicationStatusService::class, $service);

        Livewire::test(ReplicationStatus::class)
            ->assertSee('No replica is configured')
            ->call('load')
            ->assertSee('No replica is configured');
    }
}
