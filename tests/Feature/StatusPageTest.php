<?php

namespace Tests\Feature;

use App\Services\DrRunbookService;
use Tests\TestCase;

class StatusPageTest extends TestCase
{
    public function test_guest_can_view_the_status_page(): void
    {
        $this->get(route('status'))
            ->assertOk()
            ->assertSee('Status')
            ->assertSee('Panel')
            ->assertSee('Database')
            ->assertSee('Cache')
            ->assertSee('Queue');
    }

    public function test_status_page_shows_a_failed_service(): void
    {
        $this->mock(DrRunbookService::class, function ($mock): void {
            $mock->shouldReceive('getStatusPageData')->once()->andReturn([
                'panel' => ['status' => 'up', 'last_checked' => '2026-12-05T10:00:00+00:00'],
                'services' => [
                    'database' => ['status' => 'down', 'error' => 'Connection failed'],
                    'cache' => ['status' => 'up'],
                    'queue' => ['status' => 'up'],
                ],
                'uptime' => ['panel_uptime' => '12d'],
            ]);
        });

        $this->get(route('status'))
            ->assertOk()
            ->assertSee('Some systems are down')
            ->assertSee('Down')
            ->assertSee('12d');
    }

    public function test_status_page_shows_all_up_state(): void
    {
        $this->mock(DrRunbookService::class, function ($mock): void {
            $mock->shouldReceive('getStatusPageData')->once()->andReturn([
                'panel' => ['status' => 'up', 'last_checked' => '2026-12-05T10:00:00+00:00'],
                'services' => [
                    'database' => ['status' => 'up'],
                    'cache' => ['status' => 'up'],
                    'queue' => ['status' => 'up'],
                ],
                'uptime' => ['panel_uptime' => '4d'],
            ]);
        });

        $this->get(route('status'))
            ->assertOk()
            ->assertSee('All systems operational')
            ->assertSee('4d');
    }
}
