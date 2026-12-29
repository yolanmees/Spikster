<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleBottom extends Command
{
    protected $signature = 'module:bottom {--by=downloads : Field to sort by (downloads, rating, size)} {--limit=10 : Number of packages to show}';

    protected $description = 'Show lowest packages by a catalog field';

    private const ALLOWED = ['downloads', 'rating', 'size'];

    public function handle(): int
    {
        $by = (string) $this->option('by');

        if (! in_array($by, self::ALLOWED, true)) {
            $this->error(sprintf('Unknown field "%s". Use downloads, rating, or size.', $by));

            return self::FAILURE;
        }

        $limit = max(1, (int) $this->option('limit'));

        $entries = ModuleMarketplace::query()
            ->where('is_active', true)
            ->get()
            ->map(function (ModuleMarketplace $entry) use ($by): ?array {
                $value = $entry->compatibility[$by] ?? null;

                if (! is_numeric($value)) {
                    return null;
                }

                return ['package' => $entry->package_name ?: $entry->slug, 'value' => (float) $value];
            })
            ->filter()
            ->sortBy('value')
            ->take($limit)
            ->values();

        if ($entries->isEmpty()) {
            $this->info(sprintf('No %s data known.', $by));

            return self::SUCCESS;
        }

        $this->table(
            ['Package', ucfirst($by)],
            $entries->map(fn (array $row): array => [$row['package'], (string) $row['value']])->all()
        );

        return self::SUCCESS;
    }
}
