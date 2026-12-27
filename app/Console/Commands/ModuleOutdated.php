<?php

namespace App\Console\Commands;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleOutdated extends Command
{
    protected $signature = 'module:outdated';

    protected $description = 'List installed modules that are outdated compared to the catalog';

    public function handle(): int
    {
        $installed = Module::query()
            ->where('is_installed', true)
            ->get();

        $outdated = [];

        foreach ($installed as $module) {
            $package = ModuleMarketplace::query()
                ->where('slug', $module->alias)
                ->orWhere('package_name', $module->alias)
                ->first();

            if (! $package || ! $package->version || ! $module->version) {
                continue;
            }

            if (version_compare($package->version, (string) $module->version, '>')) {
                $outdated[] = [
                    'module' => $module->name,
                    'alias' => $module->alias,
                    'installed' => (string) $module->version,
                    'latest' => (string) $package->version,
                ];
            }
        }

        if (empty($outdated)) {
            $this->info('All installed modules are up to date.');

            return self::SUCCESS;
        }

        $this->table(
            ['Module', 'Alias', 'Installed', 'Latest'],
            array_map(fn (array $row): array => [$row['module'], $row['alias'], $row['installed'], $row['latest']], $outdated)
        );

        return self::SUCCESS;
    }
}
