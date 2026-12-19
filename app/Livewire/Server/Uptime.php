<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Services\UptimeService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Uptime extends Component
{
    public string $server_id;

    public int $days = 7;

    /** @var array<string, mixed> */
    public array $timeline = [
        'points' => [],
        'outages' => [],
        'uptime_percent' => 100,
        'total_outages' => 0,
        'period_days' => 7,
    ];

    /** @var array<int, int> */
    public array $periods = [7, 30];

    public function mount(string $server_id): void
    {
        $this->server_id = $server_id;
        $this->loadTimeline();
    }

    public function updatedDays(): void
    {
        if (! in_array($this->days, $this->periods, true)) {
            $this->days = 7;
        }

        $this->loadTimeline();
    }

    public function loadTimeline(): void
    {
        $server = Server::where('server_id', $this->server_id)->first();

        if (! $server) {
            $this->timeline = [
                'points' => [],
                'outages' => [],
                'uptime_percent' => 0,
                'total_outages' => 0,
                'period_days' => $this->days,
            ];

            return;
        }

        $this->timeline = app(UptimeService::class)->getTimeline($server, $this->days);
    }

    public function render(): View
    {
        return view('livewire.server.uptime');
    }
}
