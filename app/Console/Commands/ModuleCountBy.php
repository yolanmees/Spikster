<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleCountBy extends Command
{
    protected $signature = 'module:count-by {field=category : Field to count by (category, publisher, license, platform, language)}';

    protected $description = 'Count packages grouped by a catalog field';

    private const ALLOWED = ['category', 'publisher', 'license', 'platform', 'language'];

    public function handle(): int
    {
        $field = (string) $this->argument('field');

        if (! in_array($field, self::ALLOWED, true)) {
            $this->error(sprintf('Unknown field "%s". Use category, publisher, license, platform, or language.', $field));

            return self::FAILURE;
        }

        $entries = ModuleMarketplace::query()->where('is_active', true)->get();

        $counts = $entries
            ->map(function (ModuleMarketplace $entry) use ($field): string {
                $value = match ($field) {
                    'category' => $entry->compatibility['category'] ?? null,
                    'publisher' => $entry->author ?? $entry->compatibility['publisher'] ?? null,
                    'license' => $entry->compatibility['license'] ?? null,
                    'platform' => $entry->compatibility['platform'] ?? null,
                    'language' => $entry->compatibility['language'] ?? null,
                };

                return trim((string) $value) ?: 'unknown';
            })
            ->countBy()
            ->sortDesc();

        if ($counts->isEmpty()) {
            $this->info('No packages found.');

            return self::SUCCESS;
        }

        $this->table(
            [ucfirst($field), 'Packages'],
            $counts->map(fn (int $count, string $value): array => [$value, (string) $count])->all()
        );

        return self::SUCCESS;
    }
}
