<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleVersions extends Command
{
    protected $signature = 'module:versions {package? : Package name or slug}';

    protected $description = 'Show available versions for an app store package';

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

            $versions = $this->extractVersions($entry);

            if ($versions === []) {
                $this->info('No versions known.');

                return self::SUCCESS;
            }

            $this->table(['Version'], array_map(fn (string $version): array => [$version], $versions));

            return self::SUCCESS;
        }

        $entries = ModuleMarketplace::query()->where('is_active', true)->get();

        if ($entries->isEmpty()) {
            $this->info('No packages found.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($entries as $entry) {
            foreach ($this->extractVersions($entry) as $version) {
                $rows[] = [$entry->package_name ?: $entry->slug, $version];
            }
        }

        if ($rows === []) {
            $this->info('No versions known.');

            return self::SUCCESS;
        }

        $this->table(['Package', 'Version'], $rows);

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function extractVersions(ModuleMarketplace $entry): array
    {
        $candidates = [
            $entry->compatibility['versions'] ?? null,
            $entry->compatibility['available_versions'] ?? null,
            $entry->compatibility['version_history'] ?? null,
        ];

        $versions = [];

        foreach ($candidates as $candidate) {
            if (is_array($candidate)) {
                foreach ($candidate as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $versions[] = trim($item);
                    } elseif (is_array($item) && isset($item['version']) && is_string($item['version'])) {
                        $versions[] = trim($item['version']);
                    }
                }
            } elseif (is_string($candidate) && trim($candidate) !== '') {
                $versions[] = trim($candidate);
            }
        }

        if ($versions === [] && is_string($entry->version) && trim($entry->version) !== '') {
            $versions[] = trim($entry->version);
        }

        $versions = array_values(array_unique($versions));

        usort($versions, static function (string $a, string $b): int {
            return version_compare($b, $a);
        });

        return $versions;
    }
}
