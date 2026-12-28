<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleSignature extends Command
{
    protected $signature = 'module:signature {package : Package name or slug}';

    protected $description = 'Show signature information for an app store package';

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

        $signature = $package->compatibility['signature'] ?? $package->compatibility['signed'] ?? null;

        if (! is_array($signature) || empty($signature)) {
            $this->info('No signature known.');

            return self::SUCCESS;
        }

        $this->table(
            ['Field', 'Value'],
            array_map(fn ($key, $value): array => [(string) $key, (string) $value], array_keys($signature), array_values($signature))
        );

        return self::SUCCESS;
    }
}
