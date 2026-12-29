<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleAudit extends Command
{
    protected $signature = 'module:audit {package? : Package name or slug}';

    protected $description = 'Audit catalog entries for missing or suspicious fields';

    public function handle(): int
    {
        $entries = $this->argument('package')
            ? ModuleMarketplace::query()
                ->where('package_name', $this->argument('package'))
                ->orWhere('slug', $this->argument('package'))
                ->get()
            : ModuleMarketplace::query()->where('is_active', true)->get();

        if ($entries->isEmpty()) {
            $this->error('Package not found.');

            return self::FAILURE;
        }

        $rows = [];
        $issues = 0;

        foreach ($entries as $entry) {
            $missing = [];

            if (blank($entry->package_name) && blank($entry->slug)) {
                $missing[] = 'name';
            }
            if (blank($entry->version)) {
                $missing[] = 'version';
            }
            if (blank($entry->description)) {
                $missing[] = 'description';
            }
            if (blank($entry->compatibility['license'] ?? null)) {
                $missing[] = 'license';
            }
            if (blank($entry->compatibility['category'] ?? null)) {
                $missing[] = 'category';
            }

            $issues += count($missing);

            $rows[] = [
                $entry->package_name ?: $entry->slug ?: 'unknown',
                $missing === [] ? 'ok' : implode(', ', $missing),
            ];
        }

        $this->table(['Package', 'Issues'], $rows);
        $this->info(sprintf('Audited %d package(s), %d issue(s).', $entries->count(), $issues));

        return self::SUCCESS;
    }
}
