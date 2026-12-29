<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class ModuleVarianceBy extends Command
{
    protected $signature = 'module:variance-by {--by=downloads : Numeric field (downloads, rating, size)} {--group=category : Grouping field (category, publisher, license)}';

    protected $description = 'Show variance and standard deviation of a numeric catalog field per group';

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
                'variance' => $this->variance($items->pluck('value')->values()),
                'stddev' => sqrt($this->variance($items->pluck('value')->values())),
            ])
            ->sortByDesc('variance')
            ->values();

        if ($stats->isEmpty()) {
            $this->info(sprintf('No %s data known.', $by));

            return self::SUCCESS;
        }

        $this->table(
            [ucfirst($group), 'Variance', 'Std Dev'],
            $stats->map(fn (array $row): array => [$row['group'], (string) round($row['variance'], 2), (string) round($row['stddev'], 2)])->all()
        );

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, float>  $values
     */
    private function variance(Collection $values): float
    {
        $count = $values->count();

        if ($count === 0) {
            return 0.0;
        }

        $mean = $values->sum() / $count;

        $sum = 0.0;

        foreach ($values as $value) {
            $sum += ($value - $mean) ** 2;
        }

        return $sum / $count;
    }
}
