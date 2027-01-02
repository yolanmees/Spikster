<?php

namespace App\Livewire\System;

use App\Models\SecuritySnapshot;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecuritySnapshotTrendPanel extends Component
{
    /** @var array<int, array{older_id: int, newer_id: int, diffs: array<int, array{field: string, older: string, newer: string, diff: int|null}>}> */
    public array $trends = [];

    public string $format = 'json';

    public function mount(): void
    {
        $snapshots = SecuritySnapshot::query()
            ->orderByDesc('id')
            ->get();

        if ($snapshots->count() < 2) {
            return;
        }

        for ($i = 0; $i < $snapshots->count() - 1; $i++) {
            $older = $snapshots[$i + 1];
            $newer = $snapshots[$i];

            $olderPayload = $older->payload ?? [];
            $newerPayload = $newer->payload ?? [];

            $keys = array_values(array_unique(array_merge(array_keys($olderPayload), array_keys($newerPayload))));
            sort($keys);

            $diffs = [];

            foreach ($keys as $key) {
                if (! is_string($key)) {
                    continue;
                }

                $oldValue = array_key_exists($key, $olderPayload) ? $olderPayload[$key] : null;
                $newValue = array_key_exists($key, $newerPayload) ? $newerPayload[$key] : null;

                if ($oldValue !== $newValue) {
                    $diffs[] = [
                        'field' => $key,
                        'older' => $oldValue,
                        'newer' => $newValue,
                        'diff' => is_numeric($oldValue) && is_numeric($newValue) ? $newValue - $oldValue : null,
                    ];
                }
            }

            $this->trends[] = [
                'older_id' => $older->id,
                'newer_id' => $newer->id,
                'diffs' => $diffs,
            ];
        }
    }

    public function export(): StreamedResponse
    {
        $data = $this->trends;

        if ($this->format === 'csv') {
            return response()->streamDownload(function () use ($data): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['older_id', 'newer_id', 'field', 'older', 'newer', 'diff']);

                foreach ($data as $trend) {
                    foreach ($trend['diffs'] as $diff) {
                        fputcsv($handle, [
                            $trend['older_id'],
                            $trend['newer_id'],
                            $diff['field'],
                            $diff['older'],
                            $diff['newer'],
                            $diff['diff'],
                        ]);
                    }
                }

                fclose($handle);
            }, 'security-snapshot-trend.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT);
        }, 'security-snapshot-trend.json', ['Content-Type' => 'application/json']);
    }

    public function render(): View
    {
        return view('livewire.system.security-snapshot-trend-panel');
    }
}
