<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleFilterReport extends Command
{
    protected $signature = 'module:filter-report {--path= : Path to catalog JSON file} {--group=category : Group field} {--value= : Filter value}';

    protected $description = 'Report filter statistics for a group value';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/catalog.json');
        }

        if (! File::exists($path)) {
            $this->error('Catalog file not found: '.$path);

            return self::FAILURE;
        }

        $decoded = json_decode(File::get($path), true);

        if (! is_array($decoded)) {
            $this->error('Invalid catalog file.');

            return self::FAILURE;
        }

        $group = (string) $this->option('group');

        if ($group === '') {
            $group = 'category';
        }

        $value = (string) $this->option('value');

        $total = count($decoded);
        $matches = 0;

        foreach ($decoded as $entry) {
            if (isset($entry[$group]) && (string) $entry[$group] === $value) {
                $matches++;
            }
        }

        $nonMatches = $total - $matches;
        $percentage = $total > 0 ? round(($matches / $total) * 100, 2) : 0;

        $this->table(
            ['Metric', 'Value'],
            [
                ['Total entries', $total],
                ['Matches', $matches],
                ['Non-matches', $nonMatches],
                ['Match percentage', $percentage.'%'],
            ]
        );

        return self::SUCCESS;
    }
}
