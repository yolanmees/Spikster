<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class ModuleIqrBy extends Command
{
    protected $signature = 'module:iqr-by {--by=downloads : Numeric field (downloads, rating, size)} {--group=category : Grouping field (category, publisher, license)}';

    protected $description = 'Show interquartile range of a numeric catalog field per group';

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

        $stats = $entries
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
                'iqr' => $this->percentile($items->pluck('value')->sort()->values(), 75) - $this->percentile($items->pluck('value')->sort()->values(), 25),
            ])
            ->sortByDesc('iqr')
            ->values();

        if ($stats->isEmpty()) {
            $this->info(sprintf('No %s data known.', $by));

            return self::SUCCESS;
        }

        $this->table(
            [ucfirst($group), 'IQR of '.ucfirst($by)],
            $stats->map(fn (array $row): array => [$row['group'], (string) round($row['iqr'], 2)])->all()
        );

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, float>  $sorted
     */
    private function percentile(Collection $sorted, float $percent): float
    {
        $count = $sorted->count();

        if ($count === 0) {
            return 0.0;
        }

        if ($count === 1) {
            return (float) $sorted->first();
        }

        $position = ($percent / 100) * ($count - 1);
        $lower = (int) floor($position);
        $upper = (int) ceil($position);

        if ($lower === $upper) {
            return (float) $sorted[$lower];
        }

        $weight = $position - $lower;

        return (float) ($sorted[$lower] + ($sorted[$upper] - $sorted[$lower]) * $weight);
    }
}
