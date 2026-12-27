<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleCompare extends Command
{
    protected $signature = 'module:compare {packages : Comma separated package names or slugs}';

    protected $description = 'Compare up to four app store packages';

    public function handle(): int
    {
        $keys = array_values(array_filter(array_map('trim', explode(',', (string) $this->argument('packages')))));

        $packages = ModuleMarketplace::query()
            ->active()
            ->where(function ($query) use ($keys): void {
                $query->whereIn('slug', $keys)->orWhereIn('package_name', $keys);
            })
            ->get()
            ->sortBy(function (ModuleMarketplace $item) use ($keys): int {
                $slugPos = array_search($item->slug, $keys, true);
                $namePos = array_search($item->package_name, $keys, true);

                return min($slugPos === false ? PHP_INT_MAX : $slugPos, $namePos === false ? PHP_INT_MAX : $namePos);
            })
            ->take(4)
            ->values();

        if ($packages->isEmpty()) {
            $this->error('No packages found.');

            return self::FAILURE;
        }

        $this->table(
            ['Package', 'Version', 'License', 'Rating', 'Downloads'],
            $packages->map(fn (ModuleMarketplace $package): array => [
                $package->display_name,
                $package->version,
                $package->license_type,
                $package->rating,
                $package->downloads,
            ])->all()
        );

        return self::SUCCESS;
    }
}
