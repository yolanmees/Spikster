<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleSpread extends Command
{
    protected $signature = 'module:spread {--by=downloads : Field to summarize (downloads, rating, size)}';

    protected $description = 'Show spread statistics for a numeric catalog field';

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
            ->values();

        if ($values->isEmpty()) {
            $this->info(sprintf('No %s data known.', $by));

            return self::SUCCESS;
        }

        $sorted = $values->sort()->values();
        $count = $sorted->count();
        $sum = $sorted->sum();
        $min = $sorted->first();
        $max = $sorted->last();
        $avg = $sum / $count;
        $median = $count % 2 === 0
            ? ($sorted[$count / 2 - 1] + $sorted[$count / 2]) / 2
            : $sorted[(int) floor($count / 2)];

        $this->table(
            ['Statistic', 'Value'],
            [
                ['Field', $by],
                ['Count', (string) $count],
                ['Min', (string) $min],
                ['Max', (string) $max],
                ['Average', (string) round($avg, 2)],
                ['Median', (string) round($median ?? 0.0, 2)],
            ]
        );

        return self::SUCCESS;
    }
}
