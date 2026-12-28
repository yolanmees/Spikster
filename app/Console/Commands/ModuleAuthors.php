<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleAuthors extends Command
{
    protected $signature = 'module:authors';

    protected $description = 'List app store authors with package counts';

    public function handle(): int
    {
        $counts = [];

        foreach (ModuleMarketplace::query()->active()->get() as $package) {
            $author = trim((string) ($package->author ?? ''));
            if ($author === '') {
                continue;
            }

            $counts[$author] = ($counts[$author] ?? 0) + 1;
        }

        if (empty($counts)) {
            $this->info('No authors found.');

            return self::SUCCESS;
        }

        ksort($counts);

        $this->table(
            ['Author', 'Packages'],
            array_map(fn (string $author, int $total): array => [$author, (string) $total], array_keys($counts), array_values($counts))
        );

        return self::SUCCESS;
    }
}
