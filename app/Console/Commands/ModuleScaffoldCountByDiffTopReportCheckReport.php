<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldCountByDiffTopReportCheckReport extends Command
{
    protected $signature = 'module:scaffold-count-by-diff-top-report-check-report {--path= : Base directory} {--against= : Other directory} {--group=category : Group field} {--limit=10 : Maximum rows}';

    protected $description = 'Report scaffold count-by diff top report check result';

    private const ALLOWED = [
        'package_name',
        'display_name',
        'description',
        'author',
        'version',
        'category',
        'license_type',
        'repository_url',
        'documentation_url',
        'demo_url',
    ];

    public function handle(): int
    {
        $path = (string) $this->option('path');
        $against = (string) $this->option('against');

        $baseExists = $path !== '' && File::isDirectory($path);
        $againstExists = $against !== '' && File::isDirectory($against);

        if (! $baseExists) {
            $this->error('Base directory not found: '.$path);

            return self::FAILURE;
        }

        if (! $againstExists) {
            $this->error('Other directory not found: '.$against);

            return self::FAILURE;
        }

        $group = (string) $this->option('group');

        if ($group === '') {
            $group = 'category';
        }

        $validGroup = in_array($group, self::ALLOWED, true);

        $limit = (int) $this->option('limit');

        $limitValid = $limit > 0;

        $baseCounts = [];
        $otherCounts = [];

        if ($validGroup) {
            $baseCounts = $this->countBy($path, $group);
            $otherCounts = $this->countBy($against, $group);
        }

        $keys = array_unique(array_merge(array_keys($baseCounts), array_keys($otherCounts)));

        $rows = [];

        foreach ($keys as $key) {
            $old = $baseCounts[$key] ?? 0;
            $new = $otherCounts[$key] ?? 0;

            if ($old === $new) {
                continue;
            }

            $rows[] = [
                'group' => $key,
                'old' => $old,
                'new' => $new,
                'diff' => $new - $old,
                'abs' => abs($new - $old),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['abs'] <=> $a['abs']);

        $rows = array_slice($rows, 0, $limit);

        $shown = count($rows);

        $valid = false;

        if ($validGroup && $limitValid && $shown > 0) {
            $valid = true;
        }

        $this->info('Base directory exists: yes');
        $this->info('Other directory exists: yes');
        $this->info('Group: '.$group.' ('.($validGroup ? 'valid' : 'invalid').')');

        if ($limitValid) {
            $this->info('Limit valid: yes');
        } else {
            $this->info('Limit valid: no');
        }

        $this->info('Shown groups: '.$shown);
        $this->info('Valid: '.($valid ? 'yes' : 'no'));

        return self::SUCCESS;
    }

    /**
     * @return array<string, int>
     */
    private function countBy(string $directory, string $group): array
    {
        $files = File::files($directory);

        $manifestFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '-manifest.json')) {
                $manifestFiles[] = $file->getPathname();
            }
        }

        sort($manifestFiles);

        $counts = [];

        foreach ($manifestFiles as $manifestFile) {
            $decoded = json_decode(File::get($manifestFile), true);

            if (! is_array($decoded)) {
                continue;
            }

            $value = $decoded[$group] ?? null;

            $key = (is_scalar($value) && trim((string) $value) !== '') ? trim((string) $value) : 'unknown';

            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }
}
