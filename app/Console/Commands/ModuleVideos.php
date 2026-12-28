<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleVideos extends Command
{
    protected $signature = 'module:videos {package : Package name or slug}';

    protected $description = 'Show video URLs for an app store package';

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

        $videos = $this->extractVideos($entry);

        if ($videos === []) {
            $this->info('No videos known.');

            return self::SUCCESS;
        }

        $this->table(['#', 'URL'], array_map(
            static fn (int $index, string $url): array => [(string) ($index + 1), $url],
            array_keys($videos),
            $videos
        ));

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function extractVideos(ModuleMarketplace $entry): array
    {
        $compat = $entry->compatibility ?? [];

        $candidates = [
            $compat['videos'] ?? null,
            $compat['video'] ?? null,
            $compat['demo_videos'] ?? null,
        ];

        $videos = [];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $videos[] = trim($candidate);
            } elseif (is_array($candidate)) {
                foreach ($candidate as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $videos[] = trim($item);
                    } elseif (is_array($item)) {
                        foreach (['url', 'src', 'video'] as $key) {
                            if (isset($item[$key]) && is_string($item[$key]) && trim($item[$key]) !== '') {
                                $videos[] = trim($item[$key]);
                                break;
                            }
                        }
                    }
                }
            }
        }

        return array_values(array_unique($videos));
    }
}
