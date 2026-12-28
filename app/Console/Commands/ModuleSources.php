<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleSources extends Command
{
    protected $signature = 'module:sources';

    protected $description = 'Show package counts grouped by source';

    public function handle(): int
    {
        $counts = ModuleMarketplace::query()
            ->where('is_active', true)
            ->get()
            ->map(fn (ModuleMarketplace $entry): string => trim((string) ($entry->compatibility['source'] ?? $entry->source ?? 'unknown')) ?: 'unknown')
            ->countBy()
            ->sortDesc();

        if ($counts->isEmpty()) {
            $this->info('No source data known.');

            return self::SUCCESS;
        }

        $this->table(
            ['Source', 'Packages'],
            $counts->map(fn (int $count, string $source): array => [$source, (string) $count])->all()
        );

        return self::SUCCESS;
    }
}
