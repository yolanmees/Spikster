<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class ModuleDuplicates extends Command
{
    protected $signature = 'module:duplicates';

    protected $description = 'Show duplicate slugs and names in the catalog';

    public function handle(): int
    {
        $entries = ModuleMarketplace::query()->where('is_active', true)->get();

        $duplicateSlugs = $this->duplicatesFor($entries, 'slug');
        $duplicateNames = $this->duplicatesFor($entries, 'package_name');

        if ($duplicateSlugs->isEmpty() && $duplicateNames->isEmpty()) {
            $this->info('No duplicates found.');

            return self::SUCCESS;
        }

        if ($duplicateSlugs->isNotEmpty()) {
            $this->info('Duplicate slugs:');

            $this->table(
                ['Slug', 'Count'],
                $duplicateSlugs->map(fn (int $count, string $value): array => [$value, (string) $count])->all()
            );
        }

        if ($duplicateNames->isNotEmpty()) {
            $this->info('Duplicate names:');

            $this->table(
                ['Name', 'Count'],
                $duplicateNames->map(fn (int $count, string $value): array => [$value, (string) $count])->all()
            );
        }

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, ModuleMarketplace>  $entries
     * @return Collection<string, int>
     *
     * @phpstan-return Collection<string, int>
     */
    private function duplicatesFor(Collection $entries, string $field): Collection
    {
        /** @var Collection<string, int> $result */
        $result = $entries
            ->map(fn (ModuleMarketplace $entry): string => trim((string) $entry->{$field}))
            ->filter()
            ->countBy()
            ->filter(fn (int $count): bool => $count > 1)
            ->sortDesc();

        return $result;
    }
}
