<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleDependencies extends Command
{
    protected $signature = 'module:dependencies {package : Package name or slug}';

    protected $description = 'Show dependencies for an app store package';

    public function handle(): int
    {
        $package = ModuleMarketplace::query()
            ->where('package_name', $this->argument('package'))
            ->orWhere('slug', $this->argument('package'))
            ->first();

        if (! $package) {
            $this->error('Package not found.');

            return self::FAILURE;
        }

        $dependencies = (array) ($package->compatibility['dependencies'] ?? $package->compatibility['requires'] ?? []);

        if (empty($dependencies)) {
            $this->info('No dependencies known.');

            return self::SUCCESS;
        }

        $this->table(
            ['Dependency', 'Version'],
            array_map(fn ($key, $value): array => [is_string($key) ? $key : (string) $value, is_string($key) ? (string) $value : '-'], array_keys($dependencies), array_values($dependencies))
        );

        return self::SUCCESS;
    }
}
