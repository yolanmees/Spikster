<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleRandom extends Command
{
    protected $signature = 'module:random {--limit=5 : Number of packages to show} {--category= : Filter by category} {--seed= : Seed for reproducible selection}';

    protected $description = 'Show random packages from the catalog';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $category = trim((string) $this->option('category'));
        $seed = $this->option('seed');

        $query = ModuleMarketplace::query()->where('is_active', true);

        if ($category !== '') {
            $query->where(function ($builder) use ($category): void {
                $builder->where('compatibility->category', $category)
                    ->orWhere('compatibility->categories', 'like', '%'.$category.'%');
            });
        }

        $entries = $query->get();

        if ($entries->isEmpty()) {
            $this->info('No packages found.');

            return self::SUCCESS;
        }

        if ($seed !== null && $seed !== '') {
            mt_srand((int) $seed);
        }

        $selected = $entries->shuffle()->take($limit)->values();

        $this->table(
            ['Package', 'Category'],
            $selected->map(fn (ModuleMarketplace $entry): array => [
                $entry->package_name ?: $entry->slug,
                (string) ($entry->compatibility['category'] ?? ''),
            ])->all()
        );

        return self::SUCCESS;
    }
}
