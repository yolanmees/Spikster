<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleTags extends Command
{
    protected $signature = 'module:tags';

    protected $description = 'List app store tags with package counts';

    public function handle(): int
    {
        $counts = [];

        foreach (ModuleMarketplace::query()->active()->get() as $package) {
            foreach ((array) ($package->tags ?? []) as $tag) {
                if ($tag === '') {
                    continue;
                }

                $counts[$tag] = ($counts[$tag] ?? 0) + 1;
            }
        }

        if (empty($counts)) {
            $this->info('No tags found.');

            return self::SUCCESS;
        }

        ksort($counts);

        $this->table(
            ['Tag', 'Packages'],
            array_map(fn (string $tag, int $total): array => [$tag, (string) $total], array_keys($counts), array_values($counts))
        );

        return self::SUCCESS;
    }
}
