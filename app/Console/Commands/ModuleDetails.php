<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleDetails extends Command
{
    protected $signature = 'module:details {package : Package name or slug} {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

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

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = [
            'name' => $package->display_name,
            'slug' => $package->slug,
            'package' => $package->package_name,
            'version' => $package->version,
            'author' => $package->author,
            'license' => $package->license_type,
            'category' => $package->category,
            'rating' => $package->rating,
            'downloads' => $package->downloads,
            'verified' => $package->is_verified,
            'active' => $package->is_active,
            'description' => $package->description,
            'compatibility' => $package->compatibility,
        ];

        if ($out !== '') {
            if (is_dir($out)) {
                $this->error('Output path is a directory.');

                return self::FAILURE;
            }

            file_put_contents($out, json_encode($payload, JSON_PRETTY_PRINT));

            $this->info("Report written to {$out}");

            return self::SUCCESS;
        }

        if ($format === 'json') {
            $this->line(json_encode($payload));

            return self::SUCCESS;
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
