<?php

namespace App\Console\Commands;

use App\Models\Module;
use Illuminate\Console\Command;

class ModuleInstalledOverview extends Command
{
    protected $signature = 'module:installed-overview';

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
