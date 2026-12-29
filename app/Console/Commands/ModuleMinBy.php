<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleMinBy extends Command
{
    protected $signature = 'module:min-by {--by=downloads : Numeric field (downloads, rating, size)} {--group=category : Grouping field (category, publisher, license)}';

    protected $description = 'Show minimum value of a numeric catalog field per group';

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

        $minima = $entries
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

                return ['group' => $groupName, 'package' => $entry->package_name ?: $entry->slug, 'value' => (float) $value];
            })
            ->filter()
            ->groupBy('group')
            ->map(fn ($items): array => $items->sortBy('value')->first() ?? ['group' => '', 'package' => null, 'value' => 0.0])
            ->sortBy('value')
            ->values();

        if ($minima->isEmpty()) {
            $this->info(sprintf('No %s data known.', $by));

            return self::SUCCESS;
        }

        $this->table(
            [ucfirst($group), 'Package', 'Min '.ucfirst($by)],
            $minima->map(fn (array $row): array => [$row['group'], (string) ($row['package'] ?? ''), (string) $row['value']])->all()
        );

        return self::SUCCESS;
    }
}
