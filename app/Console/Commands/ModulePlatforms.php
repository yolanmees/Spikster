<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModulePlatforms extends Command
{
    protected $signature = 'module:platforms';

    protected $description = 'List supported operating systems with package counts';

    public function handle(): int
    {
        $counts = [];

        foreach (ModuleMarketplace::query()->active()->get() as $package) {
            $raw = $package->compatibility['os'] ?? $package->compatibility['operating_system'] ?? [];
            $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

            foreach ($parts as $part) {
                $platform = strtolower(trim((string) $part));
                if ($platform === '') {
                    continue;
                }

                $counts[$platform] = ($counts[$platform] ?? 0) + 1;
            }
        }

        if (empty($counts)) {
            $this->info('No platforms found.');

            return self::SUCCESS;
        }

        ksort($counts);

        $this->table(
            ['Platform', 'Packages'],
            array_map(fn (string $platform, int $total): array => [$platform, (string) $total], array_keys($counts), array_values($counts))
        );

        return self::SUCCESS;
    }
}
