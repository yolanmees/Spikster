<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleFilter extends Command
{
    protected $signature = 'module:filter {--path= : Path to catalog JSON file} {--group=category : Group field} {--value= : Filter value}';

    protected $description = 'Filter catalog entries by a group field value';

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

        $rows = [];
        $count = 0;

        foreach ($decoded as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';
            $fieldValue = isset($entry[$group]) ? (string) $entry[$group] : '';

            if ($fieldValue === $value) {
                $rows[] = [$slug];
                $count++;
            }
        }

        $this->table(['Slug'], $rows);
        $this->info('Matches: '.$count);

        return self::SUCCESS;
    }
}
