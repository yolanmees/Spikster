<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleChangelog extends Command
{
    protected $signature = 'module:changelog {--limit=10 : Number of recent releases to show}';

    protected $description = 'Show recent catalog releases with version and publish date';

    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        if ($limit < 1) {
            $limit = 10;
        }

        $packages = ModuleMarketplace::query()
            ->active()
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get();

        if ($packages->isEmpty()) {
            $this->info('No releases found.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', 'Version', 'Updated'],
            $packages->map(fn (ModuleMarketplace $package): array => [
                $package->package_name,
                $package->version ?? '-',
                (string) $package->updated_at,
            ])->all()
        );

        return self::SUCCESS;
    }
}
