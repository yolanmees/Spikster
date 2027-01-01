<?php

namespace App\Console\Commands;

use App\Models\Module;
use Illuminate\Console\Command;

class ModuleInstalledOverview extends Command
{
    protected $signature = 'module:installed-overview {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Show a read only overview of installed modules';

    public function handle(): int
    {
        $modules = Module::query()
            ->where('is_installed', true)
            ->orderBy('name')
            ->get();

        if ($modules->isEmpty()) {
            $this->info('No installed modules found.');

            return self::SUCCESS;
        }

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = [
            'total' => $modules->count(),
            'modules' => $modules->map(fn (Module $module): array => [
                'name' => $module->name,
                'alias' => $module->alias,
                'version' => $module->version,
                'is_active' => $module->is_active,
                'health_status' => $module->health_status,
                'installed_at' => $module->installed_at?->format('Y-m-d H:i'),
            ])->values()->all(),
        ];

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
            ['Name', 'Alias', 'Version', 'Active', 'Health', 'Installed At'],
            $modules->map(fn (Module $module): array => [
                $module->name,
                $module->alias,
                $module->version ?? '-',
                $module->is_active ? 'yes' : 'no',
                $module->health_status ?? '-',
                $module->installed_at?->format('Y-m-d H:i') ?? '-',
            ])->all()
        );

        return self::SUCCESS;
    }
}
