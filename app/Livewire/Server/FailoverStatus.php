<?php

namespace App\Livewire\Server;

use App\Services\FailoverWatchService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class FailoverStatus extends Component
{
    /** @var array<string, mixed> */
    public array $health = [];

    /** @var array<string, mixed> */
    public array $drift = [];

    public function mount(FailoverWatchService $watch): void
    {
        $this->load($watch);
    }

    public function load(FailoverWatchService $watch): void
    {
        $this->health = $watch->replicaHealth();
    }

    public function checkDrift(FailoverWatchService $watch): void
    {
        $settings = [
            'php' => (string) config('spikster.default_php', ''),
        ];

        $this->drift = $watch->detectDrift('panel', $settings);
    }

    public function render(): View
    {
        return view('livewire.server.failover-status');
    }
}
