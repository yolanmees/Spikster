<?php

namespace App\Livewire\Server;

use App\Services\ReplicationStatusService;
use Livewire\Component;

class ReplicationStatus extends Component
{
    /** @var array<string, mixed> */
    public array $status = [];

    public function mount(ReplicationStatusService $replication): void
    {
        $this->load($replication);
    }

    public function load(ReplicationStatusService $replication): void
    {
        $this->status = $replication->status();
    }

    public function render()
    {
        return view('livewire.server.replication-status');
    }
}
