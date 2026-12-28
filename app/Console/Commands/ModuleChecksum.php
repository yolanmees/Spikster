<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleChecksum extends Command
{
    protected $signature = 'module:checksum {package : Package name or slug}';

    protected $description = 'Show checksum/hash information for an app store package';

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

        $checksum = $package->compatibility['checksum'] ?? $package->compatibility['hash'] ?? $package->compatibility['sha256'] ?? null;

        if (! is_string($checksum) || trim($checksum) === '') {
            $this->info('No checksum known.');

            return self::SUCCESS;
        }

        $this->line(trim($checksum));

        return self::SUCCESS;
    }
}
