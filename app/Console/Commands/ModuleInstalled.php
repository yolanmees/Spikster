<?php

namespace App\Console\Commands;

use App\Models\Module;
use Illuminate\Console\Command;

class ModuleInstalled extends Command
{
    protected $signature = 'module:installed';

    protected $description = 'List installed app store modules with version and status';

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
            ['Name', 'Alias', 'Version', 'Active', 'Health'],
            $modules->map(fn (Module $module): array => [
                $module->name,
                $module->alias,
                $module->version ?? '-',
                $module->is_active ? 'yes' : 'no',
                $module->health_status ?? '-',
            ])->all()
        );

        return self::SUCCESS;
    }
}
