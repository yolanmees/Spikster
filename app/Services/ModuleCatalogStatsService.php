<?php

namespace App\Services;

use App\Models\ModuleMarketplace;

class ModuleCatalogStatsService
{
    /**
     * @return array{total_packages: int, active_packages: int, total_downloads: int, average_rating: float, by_category: array<int, int>, top_downloads: array<int, array{package_name: string, downloads: int}>}
     */
    public function summary(): array
    {
        $packages = ModuleMarketplace::query()->active()->get();

        return [
            'total_packages' => (int) ModuleMarketplace::query()->count(),
            'active_packages' => (int) $packages->count(),
            'total_downloads' => (int) $packages->sum('downloads'),
            'average_rating' => round((float) $packages->avg('rating'), 2),
            'by_category' => array_map('intval', $packages
                ->groupBy(fn (ModuleMarketplace $package): string => $package->category ?? 'uncategorized')
                ->map->count()
                ->sortDesc()
                ->all()),
            'top_downloads' => $packages
                ->sortByDesc('downloads')
                ->take(5)
                ->values()
                ->map(fn (ModuleMarketplace $package): array => [
                    'package_name' => $package->package_name,
                    'downloads' => (int) $package->downloads,
                ])
                ->values()
                ->all(),
        ];
    }
}
