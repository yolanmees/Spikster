<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldCountByDiffTopReportExport extends Command
{
    protected $signature = 'module:scaffold-count-by-diff-top-report-export {--path= : Base directory} {--against= : Other directory} {--group=category : Group field} {--limit=10 : Maximum rows} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export scaffold count-by diff top report as JSON or CSV';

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

        $payload = [
            'limit' => $limit,
            'changed' => $totalChanged,
            'shown' => $shown,
            'largest_abs' => $largestAbs,
            'largest_relative' => $largestRelative,
        ];

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['metric,value'];
            $lines[] = 'limit,'.$limit;
            $lines[] = 'changed,'.$totalChanged;
            $lines[] = 'shown,'.$shown;
            $lines[] = 'largest_abs,'.$largestAbs;
            $lines[] = 'largest_relative,'.$largestRelative;

            $output = implode("\n", $lines)."\n";
        } else {
            $output = json_encode($payload, JSON_PRETTY_PRINT);
        }

        $outPath = (string) $this->option('out');

        if ($outPath !== '') {
            File::put($outPath, (string) $output);

            $this->info('Export written to '.$outPath);
        } else {
            $this->line((string) $output);
        }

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
