<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleExportCsv extends Command
{
    protected $signature = 'module:export-csv {--path= : Output file path}';

    protected $description = 'Export catalog packages as CSV';

    public function handle(): int
    {
        $path = $this->option('path') ?: storage_path('app/module-export.csv');

        $entries = ModuleMarketplace::query()->where('is_active', true)->get();

        $handle = fopen($path, 'w');

        if ($handle === false) {
            $this->error('Could not open output file.');

            return self::FAILURE;
        }

        fputcsv($handle, ['name', 'slug', 'version', 'category']);

        foreach ($entries as $entry) {
            fputcsv($handle, [
                $entry->package_name ?: $entry->display_name,
                $entry->slug,
                $entry->version,
                $entry->compatibility['category'] ?? '',
            ]);
        }

        fclose($handle);

        $this->info(sprintf('Exported %d package(s) to %s.', $entries->count(), $path));

        return self::SUCCESS;
    }
}
