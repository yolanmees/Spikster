<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleLinks extends Command
{
    protected $signature = 'module:links {package? : Package name or slug}';

    protected $description = 'Show known links for an app store package';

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

            $links = $this->extractLinks($entry);

            if ($links === []) {
                $this->info('No links known.');

                return self::SUCCESS;
            }

            $this->table(['Type', 'URL'], $links);

            return self::SUCCESS;
        }

        $entries = ModuleMarketplace::query()->where('is_active', true)->get();

        if ($entries->isEmpty()) {
            $this->info('No packages found.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($entries as $entry) {
            foreach ($this->extractLinks($entry) as $link) {
                $rows[] = [$entry->package_name ?: $entry->slug, $link[0], $link[1]];
            }
        }

        if ($rows === []) {
            $this->info('No links known.');

            return self::SUCCESS;
        }

        $this->table(['Package', 'Type', 'URL'], $rows);

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function extractLinks(ModuleMarketplace $entry): array
    {
        $compat = $entry->compatibility ?? [];

        $candidates = [
            'homepage' => $compat['homepage'] ?? $compat['home'] ?? null,
            'repository' => $compat['repository'] ?? $compat['repo'] ?? $compat['github'] ?? null,
            'documentation' => $compat['documentation'] ?? $compat['docs'] ?? null,
            'support' => $compat['support'] ?? $compat['issues'] ?? null,
        ];

        $links = [];

        foreach ($candidates as $type => $value) {
            if (is_string($value) && trim($value) !== '') {
                $links[] = [$type, trim($value)];
            }
        }

        if (isset($compat['links']) && is_array($compat['links'])) {
            foreach ($compat['links'] as $type => $value) {
                if (is_string($value) && trim($value) !== '') {
                    $links[] = [(string) $type, trim($value)];
                }
            }
        }

        return $links;
    }
}
