<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleAvgBy extends Command
{
    protected $signature = 'module:avg-by {--by=downloads : Numeric field to average (downloads, rating, size)} {--group=category : Grouping field (category, publisher, license)}';

    protected $description = 'Show averages of a numeric catalog field grouped by another field';

    private const NUMERIC = ['downloads', 'rating', 'size'];

    private const GROUPS = ['category', 'publisher', 'license'];

    public function handle(): int
    {
        $by = (string) $this->option('by');
        $group = (string) $this->option('group');

        if (! in_array($by, self::NUMERIC, true)) {
            $this->error(sprintf('Unknown numeric field "%s". Use downloads, rating, or size.', $by));

            return self::FAILURE;
        }

        if (! in_array($group, self::GROUPS, true)) {
            $this->error(sprintf('Unknown grouping field "%s". Use category, publisher, or license.', $group));

            return self::FAILURE;
        }

        $entries = ModuleMarketplace::query()->where('is_active', true)->get();

        $averages = $entries
            ->map(function (ModuleMarketplace $entry) use ($by, $group): ?array {
                $value = $entry->compatibility[$by] ?? null;

                if (! is_numeric($value)) {
                    return null;
                }

                $groupName = match ($group) {
                    'category' => trim((string) ($entry->compatibility['category'] ?? 'unknown')) ?: 'unknown',
                    'publisher' => trim((string) ($entry->author ?? $entry->compatibility['publisher'] ?? 'unknown')) ?: 'unknown',
                    'license' => trim((string) ($entry->compatibility['license'] ?? 'unknown')) ?: 'unknown',
                };

                return ['group' => $groupName, 'value' => (float) $value];
            })
            ->filter()
            ->groupBy('group')
            ->map(fn ($items, string $groupName): array => [
                'group' => $groupName,
                'avg' => $items->reduce(fn (float $carry, array $item): float => $carry + $item['value'], 0.0) / $items->count(),
            ])
            ->sortByDesc('avg')
            ->values();

        if ($averages->isEmpty()) {
            $this->info(sprintf('No %s data known.', $by));

            return self::SUCCESS;
        }

        $this->table(
            [ucfirst($group), 'Average of '.ucfirst($by)],
            $averages->map(fn (array $row): array => [$row['group'], (string) round($row['avg'], 2)])->all()
        );

        return self::SUCCESS;
    }
}
