<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleReport extends Command
{
    protected $signature = 'module:report {--limit=10 : Number of packages to show}';

    protected $description = 'Show a compact catalog report';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $entries = ModuleMarketplace::query()->where('is_active', true)->get();

        if ($entries->isEmpty()) {
            $this->info('No packages found.');

            return self::SUCCESS;
        }

        $categories = $entries
            ->map(fn (ModuleMarketplace $entry): string => trim((string) ($entry->compatibility['category'] ?? 'uncategorized')) ?: 'uncategorized')
            ->countBy()
            ->sortDesc()
            ->take($limit);

        $publishers = $entries
            ->map(fn (ModuleMarketplace $entry): string => trim((string) ($entry->author ?? 'unknown')) ?: 'unknown')
            ->countBy()
            ->sortDesc()
            ->take($limit);

        $licenses = $entries
            ->map(fn (ModuleMarketplace $entry): string => trim((string) ($entry->compatibility['license'] ?? 'unknown')) ?: 'unknown')
            ->countBy()
            ->sortDesc()
            ->take($limit);

        $downloads = $entries
            ->map(function (ModuleMarketplace $entry): ?array {
                $value = $entry->compatibility['downloads'] ?? $entry->compatibility['download_count'] ?? null;

                if (! is_numeric($value)) {
                    return null;
                }

                return ['package' => $entry->package_name ?: $entry->slug, 'downloads' => (int) $value];
            })
            ->filter()
            ->sortByDesc('downloads')
            ->take($limit)
            ->values();

        $this->info(sprintf('Catalog report: %d active package(s).', $entries->count()));

        $this->table(['Category', 'Packages'], $categories->map(fn (int $count, string $name): array => [$name, (string) $count])->all());
        $this->table(['Publisher', 'Packages'], $publishers->map(fn (int $count, string $name): array => [$name, (string) $count])->all());
        $this->table(['License', 'Packages'], $licenses->map(fn (int $count, string $name): array => [$name, (string) $count])->all());

        if ($downloads->isNotEmpty()) {
            $this->table(['Package', 'Downloads'], $downloads->map(fn (array $row): array => [$row['package'], (string) $row['downloads']])->all());
        }

        return self::SUCCESS;
    }
}
