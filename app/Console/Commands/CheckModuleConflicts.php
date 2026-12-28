<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use App\Services\ModuleConflictService;
use Illuminate\Console\Command;

class CheckModuleConflicts extends Command
{
    protected $signature = 'module:check-conflicts {package : Package name or slug}';

    protected $description = 'Check installed module and dependency conflicts for an app store package';

    public function handle(ModuleConflictService $conflicts): int
    {
        $package = ModuleMarketplace::query()
            ->where('package_name', $this->argument('package'))
            ->orWhere('slug', $this->argument('package'))
            ->first();

        if (! $package) {
            $this->error('Package not found.');

            return self::FAILURE;
        }

        $result = $conflicts->check($package);

        if (! $result['has_conflicts']) {
            $this->info('No conflicts found.');

            return self::SUCCESS;
        }

        $this->error('Conflicts found:');

        foreach ($result['conflicts'] as $conflict) {
            $this->line(' - '.$conflict['message']);
        }

        return self::FAILURE;
    }
}
