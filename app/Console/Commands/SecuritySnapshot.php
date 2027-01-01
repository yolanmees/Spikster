<?php

namespace App\Console\Commands;

use App\Models\SecuritySnapshot as SecuritySnapshotModel;
use Illuminate\Console\Command;

class SecuritySnapshot extends Command
{
    protected $signature = 'security:snapshot';

    protected $description = 'Save a read only security summary snapshot (counts only)';

    public function handle(): int
    {
        $payload = [
            'created_at' => now()->toDateTimeString(),
        ];

        $snapshot = SecuritySnapshotModel::create([
            'payload' => $payload,
        ]);

        $this->info("Snapshot saved: {$snapshot->id}");

        return self::SUCCESS;
    }
}
