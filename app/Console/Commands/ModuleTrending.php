<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleTrending extends Command
{
    protected $signature = 'module:trending {--limit=10 : Number of packages to show}';

    protected $description = 'Show trending app store packages';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $entries = ModuleMarketplace::query()
            ->where('is_active', true)
            ->get()
            ->map(function (ModuleMarketplace $entry): ?array {
                $trend = $entry->compatibility['trend'] ?? $entry->compatibility['trending'] ?? null;

                if (is_numeric($trend)) {
                    return ['package' => $entry->package_name ?: $entry->slug, 'score' => (float) $trend];
                }

                $downloads = $entry->compatibility['downloads'] ?? $entry->compatibility['download_count'] ?? null;

                if (is_numeric($downloads)) {
                    return ['package' => $entry->package_name ?: $entry->slug, 'score' => (float) $downloads];
                }

                return null;
            })
            ->filter()
            ->sortByDesc('score')
            ->take($limit)
            ->values();

        if ($entries->isEmpty()) {
            $this->info('No trending data known.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', 'Score'],
            $entries->map(fn (array $row): array => [$row['package'], (string) $row['score']])->all()
        );

        return self::SUCCESS;
    }
}
