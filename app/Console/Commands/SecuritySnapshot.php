<?php

namespace App\Console\Commands;

use App\Models\SecuritySnapshot as SecuritySnapshotModel;
use Illuminate\Console\Command;

class SecuritySnapshot extends Command
{
    protected $signature = 'security:snapshot {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Save a read only security summary snapshot (counts only)';

    public function handle(): int
    {
        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = [
            'id' => null,
            'created_at' => now()->toDateTimeString(),
        ];

        $snapshot = SecuritySnapshotModel::create([
            'payload' => $payload,
        ]);

        $payload['id'] = $snapshot->id;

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

        $this->info("Snapshot saved: {$snapshot->id}");

        return self::SUCCESS;
    }
}
