<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleBuckets extends Command
{
    protected $signature = 'module:buckets {--by=downloads : Field to bucket (downloads, rating, size)} {--bins=5 : Number of bins}';

    protected $description = 'Show package counts grouped into numeric buckets';

    private const ALLOWED = ['downloads', 'rating', 'size'];

    public function handle(): int
    {
        $by = (string) $this->option('by');

        if (! in_array($by, self::ALLOWED, true)) {
            $this->error(sprintf('Unknown field "%s". Use downloads, rating, or size.', $by));

            return self::FAILURE;
        }

        $bins = max(1, (int) $this->option('bins'));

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

        $min = $values->min();
        $max = $values->max();
        $width = $max === $min ? 1.0 : ($max - $min) / $bins;

        $buckets = array_fill(0, $bins, 0);

        foreach ($values as $value) {
            $index = (int) floor(($value - $min) / $width);

            if ($index >= $bins) {
                $index = $bins - 1;
            }

            $buckets[$index]++;
        }

        $rows = [];

        for ($i = 0; $i < $bins; $i++) {
            $from = $min + ($i * $width);
            $to = $min + (($i + 1) * $width);

            $rows[] = [sprintf('%.2f - %.2f', $from, $to), (string) $buckets[$i]];
        }

        $this->table(['Range', 'Packages'], $rows);

        return self::SUCCESS;
    }
}
