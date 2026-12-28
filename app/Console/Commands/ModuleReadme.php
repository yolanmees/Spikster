<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleReadme extends Command
{
    protected $signature = 'module:readme {package : Package name or slug}';

    protected $description = 'Show readme/documentation text for an app store package';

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

        $readme = $this->extractReadme($entry);

        if ($readme === null) {
            $this->info('No readme known.');

            return self::SUCCESS;
        }

        $this->line($readme);

        return self::SUCCESS;
    }

    private function extractReadme(ModuleMarketplace $entry): ?string
    {
        $compat = $entry->compatibility ?? [];

        $candidates = [
            $compat['readme'] ?? null,
            $compat['readme_text'] ?? null,
            $compat['documentation'] ?? null,
            $compat['description_long'] ?? null,
            $entry->long_description ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }
}
