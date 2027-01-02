<?php

namespace App\Livewire\System;

use App\Models\SecuritySnapshot;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecuritySnapshotDiffPanel extends Component
{
    /** @var array<int, array{field: string, older: string, newer: string}> */
    public array $diffs = [];

    public string $format = 'json';

    public ?int $olderId = null;

    public ?int $newerId = null;

    public function mount(): void
    {
        $snapshots = SecuritySnapshot::query()
            ->orderByDesc('id')
            ->limit(2)
            ->get();

        if ($snapshots->count() < 2) {
            return;
        }

        $older = $snapshots[1];
        $newer = $snapshots[0];

        $this->olderId = $older->id;
        $this->newerId = $newer->id;

        $olderPayload = $older->payload ?? [];
        $newerPayload = $newer->payload ?? [];

        $keys = array_values(array_unique(array_merge(array_keys($olderPayload), array_keys($newerPayload))));
        sort($keys);

        foreach ($keys as $key) {
            if (! is_string($key)) {
                continue;
            }

            $oldValue = array_key_exists($key, $olderPayload) ? (string) $olderPayload[$key] : '(missing)';
            $newValue = array_key_exists($key, $newerPayload) ? (string) $newerPayload[$key] : '(missing)';

            if ($oldValue !== $newValue) {
                $this->diffs[] = [
                    'field' => $key,
                    'older' => $oldValue,
                    'newer' => $newValue,
                ];
            }
        }
    }

    public function export(): StreamedResponse
    {
        $data = [
            'older_id' => $this->olderId,
            'newer_id' => $this->newerId,
            'diffs' => $this->diffs,
        ];

        if ($this->format === 'csv') {
            return response()->streamDownload(function () use ($data): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['field', 'older', 'newer']);

                foreach ($data['diffs'] as $row) {
                    fputcsv($handle, [$row['field'], $row['older'], $row['newer']]);
                }

                fclose($handle);
            }, 'security-snapshot-diff.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT);
        }, 'security-snapshot-diff.json', ['Content-Type' => 'application/json']);
    }

    public function render(): View
    {
        return view('livewire.system.security-snapshot-diff-panel');
    }
}
