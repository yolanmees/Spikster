<?php

namespace App\Console\Commands;

use App\Services\ModuleCatalogStatsService;
use Illuminate\Console\Command;

class ModuleCatalogStats extends Command
{
    protected $signature = 'module:catalog-stats';

    protected $description = 'Print public app store catalog statistics';

    public function handle(ModuleCatalogStatsService $stats): int
    {
        $summary = $stats->summary();

        $this->table(
            ['Metric', 'Value'],
            [
                ['Total packages', $summary['total_packages']],
                ['Active packages', $summary['active_packages']],
                ['Total downloads', $summary['total_downloads']],
                ['Average rating', $summary['average_rating']],
            ]
        );

        foreach ($summary['by_category'] as $category => $count) {
            $this->line("{$category}: {$count}");
        }

        return self::SUCCESS;
    }
}
