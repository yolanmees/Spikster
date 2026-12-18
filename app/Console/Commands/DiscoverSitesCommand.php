<?php

namespace App\Console\Commands;

use App\Services\SiteDiscoveryService;
use Illuminate\Console\Command;

class DiscoverSitesCommand extends Command
{
    protected $signature = 'sites:discover {--dry-run : Show candidates only}';

    protected $description = 'Discover nginx vhosts as site import candidates';

    public function handle(SiteDiscoveryService $service): int
    {
        $items = $service->discover();
        $this->table(['domain', 'php', 'basepath', 'aliases'], $items->map(fn ($i) => [
            $i['domain'],
            $i['php'] ?? '?',
            $i['basepath'] ?? '?',
            implode(', ', $i['aliases']),
        ])->toArray());

        $this->info('Found '.$items->count().' candidates. Dry run only. No changes made.');

        return self::SUCCESS;
    }
}
