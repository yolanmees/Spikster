<?php

namespace App\Livewire\System;

use App\Models\SecuritySnapshot;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SecuritySnapshotsPanel extends Component
{
    /** @var array<int, array{id: int, created_at: string, payload: array<string, mixed>}> */
    public array $snapshots = [];

    public function mount(): void
    {
        $this->snapshots = SecuritySnapshot::query()
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (SecuritySnapshot $snapshot): array => [
                'id' => $snapshot->id,
                'created_at' => $snapshot->created_at?->format('Y-m-d H:i:s') ?? '-',
                'payload' => $snapshot->payload ?? [],
            ])
            ->all();
    }

    public function render(): View
    {
        return view('livewire.system.security-snapshots-panel');
    }
}
