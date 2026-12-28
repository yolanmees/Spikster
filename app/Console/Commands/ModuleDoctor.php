<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use App\Services\CompatibilityService;
use App\Services\ModuleConflictService;
use Illuminate\Console\Command;

class ModuleDoctor extends Command
{
    protected $signature = 'module:doctor {package : Package name or slug}';

    protected $description = 'Run compatibility and conflict checks for an app store package';

    public function handle(CompatibilityService $compatibility, ModuleConflictService $conflicts): int
    {
        $package = ModuleMarketplace::query()
            ->where('package_name', $this->argument('package'))
            ->orWhere('slug', $this->argument('package'))
            ->first();

        if (! $package) {
            $this->error('Package not found.');

            return self::FAILURE;
        }

        $compatibilityResult = $compatibility->check($package);
        $conflictResult = $conflicts->check($package);

        $this->info('Compatibility: '.($compatibilityResult['compatible'] ? 'ok' : 'failed'));

        foreach ($compatibilityResult['checks'] as $name => $check) {
            $this->line(' - '.ucfirst(str_replace('_', ' ', $name)).': '.($check['ok'] ? 'ok' : 'fail').' ('.$check['message'].')');
        }

        $this->info('Conflicts: '.($conflictResult['has_conflicts'] ? 'found' : 'none'));

        foreach ($conflictResult['conflicts'] as $conflict) {
            $this->line(' - '.$conflict['message']);
        }

        if ($compatibilityResult['compatible'] && ! $conflictResult['has_conflicts']) {
            $this->info('Package passes all checks.');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }
}
