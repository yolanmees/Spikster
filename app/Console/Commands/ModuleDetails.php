<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleDetails extends Command
{
    protected $signature = 'module:details {package : Package name or slug}';

    protected $description = 'Show manifest details for an app store package';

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

        $this->table(
            ['Field', 'Value'],
            [
                ['Name', $package->display_name],
                ['Slug', $package->slug],
                ['Package', $package->package_name],
                ['Version', $package->version ?? '-'],
                ['Author', $package->author ?? '-'],
                ['License', $package->license_type ?? '-'],
                ['Category', $package->category ?? '-'],
                ['Rating', (string) $package->rating],
                ['Downloads', (string) $package->downloads],
                ['Verified', $package->is_verified ? 'yes' : 'no'],
                ['Active', $package->is_active ? 'yes' : 'no'],
            ]
        );

        if ($package->description) {
            $this->line('Description: '.$package->description);
        }

        if ($package->compatibility) {
            $this->line('Compatibility: '.json_encode($package->compatibility));
        }

        return self::SUCCESS;
    }
}
