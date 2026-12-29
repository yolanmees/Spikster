<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class ModulePercentiles extends Command
{
    protected $signature = 'module:percentiles {--by=downloads : Field to summarize (downloads, rating, size)}';

    protected $description = 'Show percentiles for a numeric catalog field';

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
            ->map(fn (ModuleMarketplace $entry): ?float => is_numeric($entry->compatibility[$by] ?? null) ? (float) $entry->compatibility[$by] : null)
            ->filter()
            ->sort()
            ->values();

        if ($values->isEmpty()) {
            $this->info(sprintf('No %s data known.', $by));

            return self::SUCCESS;
        }

        $this->table(
            ['Percentile', 'Value'],
            [
                ['p25', (string) $this->percentile($values, 25)],
                ['p50', (string) $this->percentile($values, 50)],
                ['p75', (string) $this->percentile($values, 75)],
                ['p90', (string) $this->percentile($values, 90)],
                ['p99', (string) $this->percentile($values, 99)],
            ]
        );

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
