<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleOrphans extends Command
{
    protected $signature = 'module:orphans';

    protected $description = 'Show packages missing core catalog fields';

    public function handle(): int
    {
        $entries = ModuleMarketplace::query()->where('is_active', true)->get();

        $rows = [];

        foreach ($entries as $entry) {
            $missing = [];

            if (blank($entry->compatibility['category'] ?? null)) {
                $missing[] = 'category';
            }
            if (blank($entry->author) && blank($entry->compatibility['publisher'] ?? null)) {
                $missing[] = 'publisher';
            }
            if (blank($entry->compatibility['license'] ?? null)) {
                $missing[] = 'license';
            }
            if (blank($entry->version)) {
                $missing[] = 'version';
            }

            if ($missing !== []) {
                $rows[] = [$entry->package_name ?: $entry->slug ?: 'unknown', implode(', ', $missing)];
            }
        }

        if ($rows === []) {
            $this->info('All packages are complete.');

            return self::SUCCESS;
        }

        $this->table(['Package', 'Missing'], $rows);

        return self::SUCCESS;
    }
}
