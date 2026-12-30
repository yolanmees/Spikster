<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleFilterCheck extends Command
{
    protected $signature = 'module:filter-check {--path= : Path to catalog JSON file} {--group=category : Group field} {--value= : Filter value}';

    protected $description = 'Validate a filter group and value';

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

        // validate group field exists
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

        // validate value exists
        $valueExists = false;

        foreach ($decoded as $entry) {
            if (isset($entry[$group]) && (string) $entry[$group] === $value) {
                $valueExists = true;
                break;
            }
        }

        if (! $valueExists) {
            $this->error('Value not found in group '.$group.': '.$value);

            return self::FAILURE;
        }

        $count = 0;

        foreach ($decoded as $entry) {
            if (isset($entry[$group]) && (string) $entry[$group] === $value) {
                $count++;
            }
        }

        $this->info('Group: '.$group.' | Value: '.$value.' | Matches: '.$count);

        return self::SUCCESS;
    }
}
