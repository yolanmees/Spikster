<?php

namespace App\Livewire\System;

use App\Models\SecuritySnapshot;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SecuritySnapshotRetentionPanel extends Component
{
    public int $keep = 5;

    public bool $confirm = false;

    /** @var array<int, array{id: int, created_at: string}> */
    public array $toRemove = [];

    public ?string $message = null;

    public function mount(): void
    {
        $this->refresh();
    }

    public function refresh(): void
    {
        $snapshots = SecuritySnapshot::query()
            ->orderByDesc('id')
            ->get();

        $this->toRemove = [];

        foreach ($snapshots as $index => $snapshot) {
            if ($index >= $this->keep) {
                $this->toRemove[] = [
                    'id' => $snapshot->id,
                    'created_at' => $snapshot->created_at?->format('Y-m-d H:i:s') ?? '-',
                ];
            }
        }
    }

    public function delete(): void
    {
        if (! $this->confirm) {
            $this->message = 'Confirm deletion first.';

            return;
        }

        $ids = array_column($this->toRemove, 'id');

        if (empty($ids)) {
            $this->message = 'Nothing to delete.';

            return;
        }

        SecuritySnapshot::query()->whereIn('id', $ids)->delete();

        $this->message = 'Deleted '.count($ids).' snapshot(s).';

        $this->confirm = false;

        $this->refresh();
    }

    public function render(): View
    {
        return view('livewire.system.security-snapshot-retention-panel');
    }
}
