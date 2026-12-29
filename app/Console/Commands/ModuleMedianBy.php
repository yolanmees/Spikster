<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class ModuleMedianBy extends Command
{
    protected $signature = 'module:median-by {--by=downloads : Numeric field (downloads, rating, size)} {--group=category : Grouping field (category, publisher, license)}';

    protected $description = 'Show median of a numeric catalog field per group';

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

        $medians = $entries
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
            ->map(fn ($items, string $groupName): array => ['group' => $groupName, 'median' => $this->median($items->pluck('value')->sort()->values())])
            ->sortByDesc('median')
            ->values();

        if ($medians->isEmpty()) {
            $this->info(sprintf('No %s data known.', $by));

            return self::SUCCESS;
        }

        $this->table(
            [ucfirst($group), 'Median of '.ucfirst($by)],
            $medians->map(fn (array $row): array => [$row['group'], (string) round($row['median'], 2)])->all()
        );

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, float>  $sorted
     */
    private function median(Collection $sorted): float
    {
        $count = $sorted->count();

        if ($count === 0) {
            return 0.0;
        }

        if ($count === 1) {
            return (float) $sorted->first();
        }

        $middle = (int) floor($count / 2);

        if ($count % 2 === 0) {
            return ((float) $sorted[$middle - 1] + (float) $sorted[$middle]) / 2;
        }

        return (float) $sorted[$middle];
    }
}
