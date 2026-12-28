<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleFeatured extends Command
{
    protected $signature = 'module:featured {--limit=10 : Number of packages to show}';

    protected $description = 'Show featured app store packages';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $entries = ModuleMarketplace::query()
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->where('is_featured', true)
                    ->orWhere('featured', true);
            })
            ->orderBy('featured_order')
            ->limit($limit)
            ->get();

        if ($entries->isEmpty()) {
            $this->info('No featured packages known.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', 'Featured Order'],
            $entries->map(fn (ModuleMarketplace $entry): array => [
                $entry->package_name ?: $entry->slug,
                (string) ($entry->featured_order ?? ''),
            ])->all()
        );

        return self::SUCCESS;
    }
}
