<?php

namespace App\Livewire\System;

use App\Models\SecuritySnapshot;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SecuritySnapshotRetentionPanel extends Component
{
    public int $keep = 5;

    /** @var array<int, array{id: int, created_at: string}> */
    public array $toRemove = [];

    public function mount(): void
    {
        $snapshots = SecuritySnapshot::query()
            ->orderByDesc('id')
            ->get();

        foreach ($snapshots as $index => $snapshot) {
            if ($index >= $this->keep) {
                $this->toRemove[] = [
                    'id' => $snapshot->id,
                    'created_at' => $snapshot->created_at?->format('Y-m-d H:i:s') ?? '-',
                ];
            }
        }
    }

    public function render(): View
    {
        return view('livewire.system.security-snapshot-retention-panel');
    }
}
