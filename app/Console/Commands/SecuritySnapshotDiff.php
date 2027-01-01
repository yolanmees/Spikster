<?php

namespace App\Console\Commands;

use App\Models\SecuritySnapshot;
use Illuminate\Console\Command;

class SecuritySnapshotDiff extends Command
{
    protected $signature = 'security:snapshot-diff {--first= : First snapshot id} {--second= : Second snapshot id} {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Compare two security snapshots (read only)';

    public function handle(): int
    {
        $firstId = (string) $this->option('first');
        $secondId = (string) $this->option('second');

        $snapshots = SecuritySnapshot::query()
            ->orderByDesc('id')
            ->limit(2)
            ->get();

        if ($firstId !== '') {
            $first = SecuritySnapshot::query()->find($firstId);

            if (! $first) {
                $this->error('First snapshot not found.');

                return self::FAILURE;
            }

            $snapshots[0] = $first;
        }

        if ($secondId !== '') {
            $second = SecuritySnapshot::query()->find($secondId);

            if (! $second) {
                $this->error('Second snapshot not found.');

                return self::FAILURE;
            }

            $snapshots[1] = $second;
        }

        if ($snapshots->count() < 2) {
            $this->error('Need at least two snapshots to compare.');

            return self::FAILURE;
        }

        $older = $snapshots[1];
        $newer = $snapshots[0];

        $olderPayload = $older->payload ?? [];
        $newerPayload = $newer->payload ?? [];

        $keys = array_values(array_unique(array_merge(array_keys($olderPayload), array_keys($newerPayload))));
        sort($keys);

        $rows = [];
        $diffs = [];

        foreach ($keys as $key) {
            if (! is_string($key)) {
                continue;
            }

            $oldValue = array_key_exists($key, $olderPayload) ? (string) $olderPayload[$key] : '(missing)';
            $newValue = array_key_exists($key, $newerPayload) ? (string) $newerPayload[$key] : '(missing)';

            if ($oldValue !== $newValue) {
                $rows[] = [$key, $oldValue, $newValue];
                $diffs[] = ['field' => $key, 'older' => $oldValue, 'newer' => $newValue];
            }
        }

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = [
            'older_id' => $older->id,
            'newer_id' => $newer->id,
            'diffs' => $diffs,
        ];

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

        if (empty($rows)) {
            $this->info('Snapshots are identical.');

            return self::SUCCESS;
        }

        $this->table(['Field', 'Older', 'Newer'], $rows);

        return self::SUCCESS;
    }
}
