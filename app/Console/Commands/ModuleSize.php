<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleSize extends Command
{
    protected $signature = 'module:size {package? : Package name or slug}';

    protected $description = 'Show download size for app store packages';

    public function handle(): int
    {
        $package = $this->argument('package');

        if (is_string($package) && trim($package) !== '') {
            $entry = ModuleMarketplace::query()
                ->where('package_name', $package)
                ->orWhere('slug', $package)
                ->first();

            if (! $entry) {
                $this->error('Package not found.');

                return self::FAILURE;
            }

            $size = $entry->compatibility['size'] ?? $entry->compatibility['download_size'] ?? null;

            if (! is_numeric($size)) {
                $this->info('No size known.');

                return self::SUCCESS;
            }

            $this->line((string) $size);

            return self::SUCCESS;
        }

        $entries = ModuleMarketplace::query()
            ->where('is_active', true)
            ->get()
            ->map(function (ModuleMarketplace $entry): ?array {
                $size = $entry->compatibility['size'] ?? $entry->compatibility['download_size'] ?? null;

                if (! is_numeric($size)) {
                    return null;
                }

                return ['package' => $entry->package_name ?: $entry->slug, 'size' => (int) $size];
            })
            ->filter()
            ->sortByDesc('size')
            ->values();

        if ($entries->isEmpty()) {
            $this->info('No size data known.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', 'Size'],
            $entries->map(fn (array $row): array => [$row['package'], (string) $row['size']])->all()
        );

        return self::SUCCESS;
    }
}
