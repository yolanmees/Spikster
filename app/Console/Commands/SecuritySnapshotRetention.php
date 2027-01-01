<?php

namespace App\Console\Commands;

use App\Models\SecuritySnapshot;
use Illuminate\Console\Command;

class SecuritySnapshotRetention extends Command
{
    protected $signature = 'security:snapshot-retention {--keep=5 : Number of newest snapshots to keep} {--days= : Also consider snapshots older than this many days} {--delete : Actually delete retained-out snapshots (default dry run)} {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Show which security snapshots would be removed by retention (dry run, nothing deleted)';

    public function handle(): int
    {
        $keep = (int) $this->option('keep');
        $days = $this->option('days');

        $snapshots = SecuritySnapshot::query()
            ->orderByDesc('id')
            ->get();

        $toRemove = [];

        foreach ($snapshots as $index => $snapshot) {
            $remove = false;

            if ($keep >= 0 && $index >= $keep) {
                $remove = true;
            }

            if (is_numeric($days) && $snapshot->created_at !== null) {
                $cutoff = now()->subDays((int) $days);

                if ($snapshot->created_at->lt($cutoff)) {
                    $remove = true;
                }
            }

            if ($remove) {
                $toRemove[] = [
                    'id' => $snapshot->id,
                    'created_at' => $snapshot->created_at?->format('Y-m-d H:i:s') ?? '-',
                ];
            }
        }

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = [
            'keep' => $keep,
            'days' => $days,
            'total' => $snapshots->count(),
            'to_remove' => count($toRemove),
            'snapshots' => $toRemove,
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

        if (empty($toRemove)) {
            $this->info('No snapshots would be removed.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Created At'],
            array_map(fn (array $row): array => [$row['id'], $row['created_at']], $toRemove)
        );

        if ($this->option('delete')) {
            $ids = array_column($toRemove, 'id');

            /** @phpstan-ignore-next-line */
            if (count($ids) === 0) {
                $this->info('Nothing to delete.');

                return self::SUCCESS;
            }

            $this->info('Will delete '.count($ids).' snapshot(s).');

            SecuritySnapshot::query()->whereIn('id', $ids)->delete();

            $this->info('Deleted '.count($ids).' snapshot(s).');

            return self::SUCCESS;
        }

        $this->info("Total snapshots: {$snapshots->count()}, to remove: ".count($toRemove));

        return self::SUCCESS;
    }
}
