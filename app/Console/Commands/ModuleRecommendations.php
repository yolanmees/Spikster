<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleRecommendations extends Command
{
    protected $signature = 'module:recommendations {package : Package name or slug} {--limit=5 : Number of related packages to show}';

    protected $description = 'Show related catalog packages from the same category';

    public function handle(): int
    {
        $package = ModuleMarketplace::query()
            ->where('package_name', $this->argument('package'))
            ->orWhere('slug', $this->argument('package'))
            ->first();

        if (! $package) {
            $this->error('Package not found.');

            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');
        if ($limit < 1) {
            $limit = 5;
        }

        $related = ModuleMarketplace::query()
            ->active()
            ->where('package_name', '!=', $package->package_name)
            ->where('slug', '!=', $package->slug)
            ->when($package->category, fn ($query, $category) => $query->where('category', $category))
            ->orderByDesc('rating')
            ->limit($limit)
            ->get();

        if ($related->isEmpty()) {
            $this->info('No related packages found.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', 'Slug', 'Version', 'Rating'],
            $related->map(fn (ModuleMarketplace $item): array => [
                $item->display_name,
                $item->slug,
                $item->version ?? '-',
                (string) $item->rating,
            ])->all()
        );

        return self::SUCCESS;
    }
}
