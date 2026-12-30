<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleFilterBy extends Command
{
    protected $signature = 'module:filter-by {--path= : Path to catalog JSON file} {--group=category : Group field}';

    protected $description = 'Count entries per distinct group value';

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

        // validate field exists
        $fieldExists = false;

        foreach ($decoded as $entry) {
            if (isset($entry[$group])) {
                $fieldExists = true;
                break;
            }
        }

        if (! $fieldExists) {
            $this->error('Unknown group field: '.$group);

            return self::FAILURE;
        }

        $counts = [];

        foreach ($decoded as $entry) {
            $value = isset($entry[$group]) ? (string) $entry[$group] : '(none)';

            if (! isset($counts[$value])) {
                $counts[$value] = 0;
            }

            $counts[$value]++;
        }

        arsort($counts);

        $rows = [];

        foreach ($counts as $value => $count) {
            $rows[] = [$value, $count];
        }

        $this->table(['Value', 'Count'], $rows);

        return self::SUCCESS;
    }
}
