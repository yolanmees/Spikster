<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use App\Services\CompatibilityService;
use Illuminate\Console\Command;

class ModuleCompatibility extends Command
{
    protected $signature = 'module:compatibility {package : Package name or slug}';

    protected $description = 'Run compatibility checks for an app store package';

    public function handle(CompatibilityService $compatibility): int
    {
        $package = ModuleMarketplace::query()
            ->where('package_name', $this->argument('package'))
            ->orWhere('slug', $this->argument('package'))
            ->first();

        if (! $package) {
            $this->error('Package not found.');

            return self::FAILURE;
        }

        $result = $compatibility->check($package);

        foreach ($result['checks'] as $name => $check) {
            $this->line(ucfirst(str_replace('_', ' ', $name)).': '.($check['ok'] ? 'ok' : 'fail').' - '.$check['message']);
        }

        if ($result['compatible']) {
            $this->info('Package is compatible.');

            return self::SUCCESS;
        }

        $this->error('Package is not compatible.');

        return self::FAILURE;
    }
}
