<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleExport extends Command
{
    protected $signature = 'module:export {--path= : Output file path}';

    protected $description = 'Export the app store catalog to JSON';

    public function handle(): int
    {
        $packages = ModuleMarketplace::query()
            ->active()
            ->orderBy('package_name')
            ->get()
            ->map(fn (ModuleMarketplace $package): array => [
                'package_name' => $package->package_name,
                'slug' => $package->slug,
                'display_name' => $package->display_name,
                'description' => $package->description,
                'author' => $package->author,
                'version' => $package->version,
                'license_type' => $package->license_type,
                'category' => $package->category,
                'rating' => $package->rating,
                'downloads' => $package->downloads,
                'is_verified' => $package->is_verified,
                'is_free' => $package->isFree(),
            ])
            ->values()
            ->all();

        $json = json_encode($packages, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $path = $this->option('path');

        if (is_string($path) && $path !== '') {
            file_put_contents($path, $json.PHP_EOL);
            $this->info('Exported '.(int) count($packages).' packages to '.$path.'.');

            return self::SUCCESS;
        }

        $this->line((string) $json);

        return self::SUCCESS;
    }
}
