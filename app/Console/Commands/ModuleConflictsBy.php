<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleConflictsBy extends Command
{
    protected $signature = 'module:conflicts-by {--path= : Path to snapshot JSON file} {--export= : Path to grouped export file} {--group=category : Group field}';

    protected $description = 'Report conflicts per group';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '' || ! File::exists($path)) {
            $this->error('Snapshot file not found: '.$path);

            return self::FAILURE;
        }

        $snapshot = json_decode(File::get($path), true);

        if (! is_array($snapshot)) {
            $this->error('Invalid snapshot file.');

            return self::FAILURE;
        }

        $exportPath = (string) $this->option('export');

        if ($exportPath === '' || ! File::exists($exportPath)) {
            $this->error('Export file not found: '.$exportPath);

            return self::FAILURE;
        }

        $export = json_decode(File::get($exportPath), true);

        if (! is_array($export)) {
            $this->error('Invalid export file.');

            return self::FAILURE;
        }

        $groupField = (string) $this->option('group');

        if ($groupField === '') {
            $groupField = 'category';
        }

        $indexed = [];

        foreach ($snapshot as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';

            if ($slug !== '') {
                $indexed[$slug] = $entry;
            }
        }

        $exported = [];

        foreach ($export as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '';

            if ($slug !== '') {
                $exported[$slug] = $entry;
            }
        }

        $groups = [];

        foreach ($indexed as $slug => $entry) {
            $groupValue = isset($entry[$groupField]) ? (string) $entry[$groupField] : (isset($entry['group']) ? (string) $entry['group'] : '(none)');

            if (! isset($groups[$groupValue])) {
                $groups[$groupValue] = ['conflict' => 0, 'only_snapshot' => 0, 'only_export' => 0];
            }

            if (! isset($exported[$slug])) {
                $groups[$groupValue]['only_snapshot']++;

                continue;
            }

            $exportEntry = $exported[$slug];
            $diff = false;

            foreach (['category', 'group', 'version', 'checksum'] as $field) {
                $a = isset($entry[$field]) ? (string) $entry[$field] : '';
                $b = isset($exportEntry[$field]) ? (string) $exportEntry[$field] : (isset($exportEntry['group']) && $field === 'category' ? (string) $exportEntry['group'] : '');

                if ($a !== '' && $b !== '' && $a !== $b) {
                    $diff = true;
                    break;
                }
            }

            if ($diff) {
                $groups[$groupValue]['conflict']++;
            }
        }

        foreach ($exported as $slug => $entry) {
            if (isset($indexed[$slug])) {
                continue;
            }

            $groupValue = isset($entry[$groupField]) ? (string) $entry[$groupField] : (isset($entry['group']) ? (string) $entry['group'] : '(none)');

            if (! isset($groups[$groupValue])) {
                $groups[$groupValue] = ['conflict' => 0, 'only_snapshot' => 0, 'only_export' => 0];
            }

            $groups[$groupValue]['only_export']++;
        }

        $rows = [];

        foreach ($groups as $name => $counts) {
            $rows[] = [$name, $counts['conflict'], $counts['only_snapshot'], $counts['only_export']];
        }

        $this->table(['Group', 'Conflicts', 'Only snapshot', 'Only export'], $rows);

        return self::SUCCESS;
    }
}
