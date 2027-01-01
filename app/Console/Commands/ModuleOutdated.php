<?php

namespace App\Console\Commands;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleOutdated extends Command
{
    protected $signature = 'module:outdated {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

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

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = [
            'total' => count($outdated),
            'outdated' => $outdated,
        ];

        if (empty($outdated)) {
            if ($format === 'json') {
                $this->line(json_encode($payload));
            } elseif ($out !== '') {
                if (is_dir($out)) {
                    $this->error('Output path is a directory.');

                    return self::FAILURE;
                }

                file_put_contents($out, json_encode($payload, JSON_PRETTY_PRINT));

                $this->info("Report written to {$out}");
            } else {
                $this->info('All installed modules are up to date.');
            }

            return self::SUCCESS;
        }

        if ($out !== '') {
            if (is_dir($out)) {
                $this->error('Output path is a directory.');

                return self::FAILURE;
            }

            file_put_contents($out, json_encode($payload, JSON_PRETTY_PRINT));

            $this->info("Report written to {$out}");

            return self::SUCCESS;
        }

        if ($format === 'json') {
            $this->line(json_encode($payload));

            return self::SUCCESS;
        }

        $this->table(
            ['Module', 'Alias', 'Installed', 'Latest'],
            array_map(fn (array $row): array => [$row['module'], $row['alias'], $row['installed'], $row['latest']], $outdated)
        );

        return self::SUCCESS;
    }
}
