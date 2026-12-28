<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleKeywords extends Command
{
    protected $signature = 'module:keywords';

    protected $description = 'Show package counts grouped by keyword';

    public function handle(): int
    {
        $counts = ModuleMarketplace::query()
            ->where('is_active', true)
            ->get()
            ->flatMap(function (ModuleMarketplace $entry): array {
                $keywords = $entry->compatibility['keywords'] ?? $entry->compatibility['tags'] ?? [];

                if (is_string($keywords)) {
                    $keywords = preg_split('/[,\s]+/', $keywords) ?: [];
                }

                if (! is_array($keywords)) {
                    return [];
                }

                return array_values(array_filter(array_map(
                    static fn ($keyword): string => trim((string) $keyword),
                    $keywords
                )));
            })
            ->countBy()
            ->sortDesc();

        if ($counts->isEmpty()) {
            $this->info('No keyword data known.');

            return self::SUCCESS;
        }

        $this->table(
            ['Keyword', 'Packages'],
            $counts->map(fn (int $count, string $keyword): array => [$keyword, (string) $count])->all()
        );

        return self::SUCCESS;
    }
}
