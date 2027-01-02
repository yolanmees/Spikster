<?php

namespace App\Livewire\System;

use App\Models\SecuritySnapshot;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecuritySnapshotsPanel extends Component
{
    /** @var array<int, array{id: int, created_at: string, payload: array<string, mixed>}> */
    public array $snapshots = [];

    public string $format = 'json';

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

    public function export(): StreamedResponse
    {
        $data = $this->snapshots;

        if ($this->format === 'csv') {
            return response()->streamDownload(function () use ($data): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['id', 'created_at', 'fields']);

                foreach ($data as $row) {
                    fputcsv($handle, [$row['id'], $row['created_at'], count($row['payload'])]);
                }

                fclose($handle);
            }, 'security-snapshots.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT);
        }, 'security-snapshots.json', ['Content-Type' => 'application/json']);
    }

    public function render(): View
    {
        return view('livewire.system.security-snapshots-panel');
    }
}
