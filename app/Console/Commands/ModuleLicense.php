<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleLicense extends Command
{
    protected $signature = 'module:license {package? : Package name or slug} {--all : Show licenses for all catalog packages}';

    protected $description = 'Show the license of one or all app store packages';

    public function handle(): int
    {
        if ($this->option('all')) {
            $packages = ModuleMarketplace::query()->orderBy('package_name')->get();

            $this->table(
                ['Package', 'License'],
                $packages->map(fn (ModuleMarketplace $package): array => [
                    $package->package_name,
                    $package->license_type ?? '-',
                ])->all()
            );

            return self::SUCCESS;
        }

        $package = ModuleMarketplace::query()
            ->where('package_name', $this->argument('package'))
            ->orWhere('slug', $this->argument('package'))
            ->first();

        if (! $package) {
            $this->error('Package not found.');

            return self::FAILURE;
        }

        $this->line($package->license_type ?? '-');

        return self::SUCCESS;
    }
}
