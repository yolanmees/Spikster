<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleDownloads extends Command
{
    protected $signature = 'module:downloads {--limit=10 : Number of packages to show}';

    protected $description = 'Show most downloaded app store packages';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $entries = ModuleMarketplace::query()
            ->where('is_active', true)
            ->get()
            ->map(function (ModuleMarketplace $entry): ?array {
                $downloads = $entry->compatibility['downloads'] ?? $entry->compatibility['download_count'] ?? null;

                if (! is_numeric($downloads)) {
                    return null;
                }

                return ['package' => $entry->package_name ?: $entry->slug, 'downloads' => (int) $downloads];
            })
            ->filter()
            ->sortByDesc('downloads')
            ->take($limit)
            ->values();

        if ($entries->isEmpty()) {
            $this->info('No download data known.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', 'Downloads'],
            $entries->map(fn (array $row): array => [$row['package'], (string) $row['downloads']])->all()
        );

        return self::SUCCESS;
    }
}
