<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleUpdated extends Command
{
    protected $signature = 'module:updated {--limit=10 : Number of packages to show}';

    protected $description = 'Show recently updated app store packages';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $entries = ModuleMarketplace::query()
            ->where('is_active', true)
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get();

        if ($entries->isEmpty()) {
            $this->info('No recently updated packages.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', 'Updated At'],
            $entries->map(fn (ModuleMarketplace $entry): array => [
                $entry->package_name ?: $entry->slug,
                optional($entry->updated_at)->format('Y-m-d H:i:s') ?? 'n/a',
            ])->all()
        );

        return self::SUCCESS;
    }
}
