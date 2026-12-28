<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleLanguages extends Command
{
    protected $signature = 'module:languages';

    protected $description = 'List supported languages with package counts';

    public function handle(): int
    {
        $counts = [];

        foreach (ModuleMarketplace::query()->active()->get() as $package) {
            $raw = $package->compatibility['languages'] ?? $package->compatibility['language'] ?? [];
            $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

            foreach ($parts as $part) {
                $language = strtolower(trim((string) $part));
                if ($language === '') {
                    continue;
                }

                $counts[$language] = ($counts[$language] ?? 0) + 1;
            }
        }

        if (empty($counts)) {
            $this->info('No languages found.');

            return self::SUCCESS;
        }

        ksort($counts);

        $this->table(
            ['Language', 'Packages'],
            array_map(fn (string $language, int $total): array => [$language, (string) $total], array_keys($counts), array_values($counts))
        );

        return self::SUCCESS;
    }
}
