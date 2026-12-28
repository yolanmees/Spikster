<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleIcons extends Command
{
    protected $signature = 'module:icons {package? : Package name or slug}';

    protected $description = 'Show icon/logo URLs for app store packages';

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

            $icons = $this->extractIcons($entry);

            if ($icons === []) {
                $this->info('No icons known.');

                return self::SUCCESS;
            }

            $this->table(['#', 'URL'], array_map(
                static fn (int $index, string $url): array => [(string) ($index + 1), $url],
                array_keys($icons),
                $icons
            ));

            return self::SUCCESS;
        }

        $entries = ModuleMarketplace::query()->where('is_active', true)->get();

        if ($entries->isEmpty()) {
            $this->info('No packages found.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($entries as $entry) {
            foreach ($this->extractIcons($entry) as $icon) {
                $rows[] = [$entry->package_name ?: $entry->slug, $icon];
            }
        }

        if ($rows === []) {
            $this->info('No icons known.');

            return self::SUCCESS;
        }

        $this->table(['Package', 'Icon'], $rows);

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function extractIcons(ModuleMarketplace $entry): array
    {
        $compat = $entry->compatibility ?? [];

        $candidates = [
            $compat['icon'] ?? null,
            $compat['icon_url'] ?? null,
            $compat['logo'] ?? null,
            $compat['logo_url'] ?? null,
            $compat['image'] ?? null,
        ];

        $icons = [];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $icons[] = trim($candidate);
            } elseif (is_array($candidate)) {
                foreach ($candidate as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $icons[] = trim($item);
                    } elseif (is_array($item)) {
                        foreach (['url', 'src', 'icon', 'logo'] as $key) {
                            if (isset($item[$key]) && is_string($item[$key]) && trim($item[$key]) !== '') {
                                $icons[] = trim($item[$key]);
                                break;
                            }
                        }
                    }
                }
            }
        }

        return array_values(array_unique($icons));
    }
}
