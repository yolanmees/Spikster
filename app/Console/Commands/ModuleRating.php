<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleRating extends Command
{
    protected $signature = 'module:rating {--limit=10 : Number of packages to show}';

    protected $description = 'Show highest rated app store packages';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $entries = ModuleMarketplace::query()
            ->where('is_active', true)
            ->get()
            ->map(function (ModuleMarketplace $entry): ?array {
                $rating = $entry->compatibility['rating'] ?? $entry->compatibility['average_rating'] ?? null;

                if (! is_numeric($rating)) {
                    return null;
                }

                return ['package' => $entry->package_name ?: $entry->slug, 'rating' => (float) $rating];
            })
            ->filter()
            ->sortByDesc('rating')
            ->take($limit)
            ->values();

        if ($entries->isEmpty()) {
            $this->info('No ratings known.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', 'Rating'],
            $entries->map(fn (array $row): array => [$row['package'], (string) $row['rating']])->all()
        );

        return self::SUCCESS;
    }
}
