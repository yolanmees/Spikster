<?php

namespace App\Console\Commands;

use App\Models\SecuritySnapshot;
use Illuminate\Console\Command;

class SecuritySnapshotTrend extends Command
{
    protected $signature = 'security:snapshot-trend {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Show trends between consecutive security snapshots (read only)';

    public function handle(): int
    {
        $snapshots = SecuritySnapshot::query()
            ->orderByDesc('id')
            ->get();

        if ($snapshots->count() < 2) {
            $this->error('Need at least two snapshots to show a trend.');

            return self::FAILURE;
        }

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $trends = [];

        for ($i = 0; $i < $snapshots->count() - 1; $i++) {
            $newer = $snapshots[$i];
            $older = $snapshots[$i + 1];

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

            $trends[] = [
                'older_id' => $older->id,
                'newer_id' => $newer->id,
                'diffs' => $diffs,
            ];
        }

        $payload = ['trends' => $trends];

        if ($out !== '') {
            if (is_dir($out)) {
                $this->error('Output path is a directory.');

                return self::FAILURE;
            }

            file_put_contents($out, json_encode($payload, JSON_PRETTY_PRINT));

            $this->info("Report written to {$out}");

            return self::SUCCESS;
        }

        if ($format === 'json') {
            $this->line(json_encode($payload));

            return self::SUCCESS;
        }

        foreach ($trends as $trend) {
            $this->info("Snapshot #{$trend['older_id']} -> #{$trend['newer_id']}");

            $rows = array_map(fn (array $d): array => [
                $d['field'],
                (string) $d['older'],
                (string) $d['newer'],
                $d['diff'] === null ? '-' : (string) $d['diff'],
            ], $trend['diffs']);

            if (empty($rows)) {
                $this->line('  No changes.');
            } else {
                $this->table(['Field', 'Older', 'Newer', 'Diff'], $rows);
            }
        }

        return self::SUCCESS;
    }
}
