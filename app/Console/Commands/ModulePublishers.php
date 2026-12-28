<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModulePublishers extends Command
{
    protected $signature = 'module:publishers';

    protected $description = 'List app store publishers with package counts';

    public function handle(): int
    {
        $counts = [];

        foreach (ModuleMarketplace::query()->active()->get() as $package) {
            $publisher = trim((string) ($package->author ?? ''));
            if ($publisher === '') {
                continue;
            }

            $counts[$publisher] = ($counts[$publisher] ?? 0) + 1;
        }

        if (empty($counts)) {
            $this->info('No publishers found.');

            return self::SUCCESS;
        }

        ksort($counts);

        $this->table(
            ['Publisher', 'Packages'],
            array_map(fn (string $publisher, int $total): array => [$publisher, (string) $total], array_keys($counts), array_values($counts))
        );

        return self::SUCCESS;
    }
}
