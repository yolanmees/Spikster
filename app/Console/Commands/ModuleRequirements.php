<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleRequirements extends Command
{
    protected $signature = 'module:requirements';

    protected $description = 'List required PHP versions with package counts';

    public function handle(): int
    {
        $counts = [];

        foreach (ModuleMarketplace::query()->active()->get() as $package) {
            $raw = $package->compatibility['php'] ?? $package->compatibility['php_version'] ?? $package->compatibility['requires_php'] ?? null;
            if ($raw === null) {
                continue;
            }

            $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

            foreach ($parts as $part) {
                $requirement = trim((string) $part);
                if ($requirement === '') {
                    continue;
                }

                $counts[$requirement] = ($counts[$requirement] ?? 0) + 1;
            }
        }

        if (empty($counts)) {
            $this->info('No requirements found.');

            return self::SUCCESS;
        }

        ksort($counts);

        $this->table(
            ['Requirement', 'Packages'],
            array_map(fn (string $requirement, int $total): array => [$requirement, (string) $total], array_keys($counts), array_values($counts))
        );

        return self::SUCCESS;
    }
}
