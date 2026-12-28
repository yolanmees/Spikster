<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleDiff extends Command
{
    protected $signature = 'module:diff {package : Package name or slug}';

    protected $description = 'Compare installed version with latest catalog version';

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

        $installed = $this->extractVersion($entry, ['installed_version', 'current_version']);
        $latest = $this->extractVersion($entry, ['version', 'latest_version', 'newest_version']);

        if ($installed === null && $latest === null) {
            $this->info('No version data known.');

            return self::SUCCESS;
        }

        $this->table(
            ['Field', 'Value'],
            [
                ['Installed', $installed ?? 'unknown'],
                ['Latest', $latest ?? 'unknown'],
                ['Upgrade available', $this->hasUpgrade($installed, $latest) ? 'yes' : 'no'],
            ]
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<int, string>  $keys
     */
    private function extractVersion(ModuleMarketplace $entry, array $keys): ?string
    {
        $compat = $entry->compatibility ?? [];

        foreach ($keys as $key) {
            if (isset($compat[$key]) && is_string($compat[$key]) && trim($compat[$key]) !== '') {
                return trim($compat[$key]);
            }
        }

        if (in_array('version', $keys, true) && is_string($entry->version) && trim($entry->version) !== '') {
            return trim($entry->version);
        }

        return null;
    }

    private function hasUpgrade(?string $installed, ?string $latest): bool
    {
        if ($installed === null || $latest === null) {
            return false;
        }

        return version_compare($latest, $installed, '>');
    }
}
