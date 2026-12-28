<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleScreenshots extends Command
{
    protected $signature = 'module:screenshots {package : Package name or slug}';

    protected $description = 'Show screenshot/image URLs for an app store package';

    public function handle(): int
    {
        $entry = ModuleMarketplace::query()
            ->where('package_name', $this->argument('package'))
            ->orWhere('slug', $this->argument('package'))
            ->first();

        if (! $entry) {
            $this->error('Package not found.');

            return self::FAILURE;
        }

        $screenshots = $this->extractScreenshots($entry);

        if ($screenshots === []) {
            $this->info('No screenshots known.');

            return self::SUCCESS;
        }

        $this->table(['#', 'URL'], array_map(
            static fn (int $index, string $url): array => [(string) ($index + 1), $url],
            array_keys($screenshots),
            $screenshots
        ));

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function extractScreenshots(ModuleMarketplace $entry): array
    {
        $compat = $entry->compatibility ?? [];

        $candidates = [
            $compat['screenshots'] ?? null,
            $compat['images'] ?? null,
            $compat['gallery'] ?? null,
        ];

        $urls = [];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $urls[] = trim($candidate);
            } elseif (is_array($candidate)) {
                foreach ($candidate as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $urls[] = trim($item);
                    } elseif (is_array($item)) {
                        foreach (['url', 'src', 'image'] as $key) {
                            if (isset($item[$key]) && is_string($item[$key]) && trim($item[$key]) !== '') {
                                $urls[] = trim($item[$key]);
                                break;
                            }
                        }
                    }
                }
            }
        }

        return array_values(array_unique($urls));
    }
}
