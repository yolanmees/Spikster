<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleSearch extends Command
{
    protected $signature = 'module:search {term : Search term} {--category= : Filter by category}';

    protected $description = 'Search the app store catalog by name, slug or description';

    public function handle(): int
    {
        $term = (string) $this->argument('term');
        $category = $this->option('category');

        $query = ModuleMarketplace::query()->active();

        if ($category) {
            $query->where('category', $category);
        }

        $results = $query->get()->filter(function (ModuleMarketplace $package) use ($term): bool {
            $haystack = strtolower(implode(' ', [
                $package->display_name,
                $package->package_name,
                $package->slug,
                (string) $package->description,
                (string) $package->author,
            ]));

            return str_contains($haystack, strtolower($term));
        })->values();

        if ($results->isEmpty()) {
            $this->info('No packages found.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', 'Slug', 'Version', 'Category', 'Rating'],
            $results->map(fn (ModuleMarketplace $package): array => [
                $package->display_name,
                $package->slug,
                $package->version ?? '-',
                $package->category ?? '-',
                (string) $package->rating,
            ])->all()
        );

        return self::SUCCESS;
    }
}
