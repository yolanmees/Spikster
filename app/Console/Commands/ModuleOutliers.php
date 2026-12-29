<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class ModuleOutliers extends Command
{
    protected $signature = 'module:outliers {--by=downloads : Field to check (downloads, rating, size)}';

    protected $description = 'Show statistical outliers for a numeric catalog field';

    private const ALLOWED = ['downloads', 'rating', 'size'];

    public function handle(): int
    {
        $by = (string) $this->option('by');

        if (! in_array($by, self::ALLOWED, true)) {
            $this->error(sprintf('Unknown field "%s". Use downloads, rating, or size.', $by));

            return self::FAILURE;
        }

        $values = ModuleMarketplace::query()
            ->where('is_active', true)
            ->get()
            ->map(fn (ModuleMarketplace $entry): ?array => is_numeric($entry->compatibility[$by] ?? null)
                ? ['package' => $entry->package_name ?: $entry->slug, 'value' => (float) $entry->compatibility[$by]]
                : null)
            ->filter()
            ->values();

        if ($values->isEmpty()) {
            $this->info(sprintf('No %s data known.', $by));

            return self::SUCCESS;
        }

        $sorted = $values->pluck('value')->sort()->values();
        $count = $sorted->count();

        $q1 = $this->percentile($sorted, 25);
        $q3 = $this->percentile($sorted, 75);
        $iqr = $q3 - $q1;
        $lower = $q1 - (1.5 * $iqr);
        $upper = $q3 + (1.5 * $iqr);

        $outliers = $values->filter(fn (array $row): bool => $row['value'] < $lower || $row['value'] > $upper)->values();

        if ($outliers->isEmpty()) {
            $this->info('No outliers found.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', ucfirst($by)],
            $outliers->map(fn (array $row): array => [$row['package'], (string) $row['value']])->all()
        );

        $this->info(sprintf('IQR rule: below %.2f or above %.2f.', $lower, $upper));

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, float>  $sorted
     */
    private function percentile(Collection $sorted, float $percent): float
    {
        $count = $sorted->count();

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
