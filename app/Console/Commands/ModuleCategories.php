<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleCategories extends Command
{
    protected $signature = 'module:categories';

    protected $description = 'List app store categories with package counts';

    public function handle(): int
    {
        $counts = ModuleMarketplace::query()
            ->active()
            ->selectRaw('COALESCE(category, "uncategorized") as category, COUNT(*) as total')
            ->groupBy('category')
            ->orderBy('category')
            ->get();

        if ($counts->isEmpty()) {
            $this->info('No categories found.');

            return self::SUCCESS;
        }

        $this->table(
            ['Category', 'Packages'],
            array_map(fn ($row): array => [(string) $row->category, (string) ($row->getAttribute('total'))], $counts->all())
        );

        return self::SUCCESS;
    }
}
