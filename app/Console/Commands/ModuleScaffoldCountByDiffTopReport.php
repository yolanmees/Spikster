<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldCountByDiffTopReport extends Command
{
    protected $signature = 'module:scaffold-count-by-diff-top-report {--path= : Base directory} {--against= : Other directory} {--group=category : Group field} {--limit=10 : Maximum rows}';

    protected $description = 'Report top scaffold count-by diff groups between two directories';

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

        if ($path === '' || ! File::isDirectory($path)) {
            $this->error('Base directory not found: '.$path);

            return self::FAILURE;
        }

        if ($against === '' || ! File::isDirectory($against)) {
            $this->error('Other directory not found: '.$against);

            return self::FAILURE;
        }

        $group = (string) $this->option('group');

        if ($group === '') {
            $group = 'category';
        }

        if (! in_array($group, self::ALLOWED, true)) {
            $this->error(sprintf('Unknown field "%s". Use %s.', $group, implode(', ', self::ALLOWED)));

            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');

        if ($limit < 1) {
            $limit = 10;
        }

        $baseCounts = $this->countBy($path, $group);
        $otherCounts = $this->countBy($against, $group);

        $keys = array_unique(array_merge(array_keys($baseCounts), array_keys($otherCounts)));

        $rows = [];

        foreach ($keys as $key) {
            $old = $baseCounts[$key] ?? 0;
            $new = $otherCounts[$key] ?? 0;

            if ($old === $new) {
                continue;
            }

            $diff = $new - $old;
            $relative = $old > 0 ? (int) round(($diff / $old) * 100) : 100;

            $rows[] = [
                'group' => $key,
                'old' => $old,
                'new' => $new,
                'diff' => $diff,
                'abs' => abs($diff),
                'relative' => $relative,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['abs'] <=> $a['abs']);

        $totalChanged = count($rows);

        $rows = array_slice($rows, 0, $limit);

        $shown = count($rows);

        $largestAbs = $rows[0]['abs'] ?? 0;
        $largestRelative = 0;

        foreach ($rows as $row) {
            if (abs($row['relative']) > abs($largestRelative)) {
                $largestRelative = $row['relative'];
            }
        }

        $this->info('Limit: '.$limit);
        $this->info('Changed groups: '.$totalChanged);
        $this->info('Shown groups: '.$shown);
        $this->info('Largest absolute change: '.$largestAbs);
        $this->info('Largest relative change: '.$largestRelative.'%');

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
