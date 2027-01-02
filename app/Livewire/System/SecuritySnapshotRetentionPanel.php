<?php

namespace App\Livewire\System;

use App\Models\SecuritySnapshot;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public string $format = 'json';

    public function export(): StreamedResponse
    {
        $data = [
            'keep' => $this->keep,
            'to_remove' => $this->toRemove,
        ];

        if ($this->format === 'csv') {
            return response()->streamDownload(function () use ($data): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['id', 'created_at']);

                foreach ($data['to_remove'] as $row) {
                    fputcsv($handle, [$row['id'], $row['created_at']]);
                }

                fclose($handle);
            }, 'security-snapshot-retention.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT);
        }, 'security-snapshot-retention.json', ['Content-Type' => 'application/json']);
    }

    public function render(): View
    {
        return view('livewire.system.security-snapshot-retention-panel');
    }
}
