<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleScaffoldCountByDiffListExport extends Command
{
    protected $signature = 'module:scaffold-count-by-diff-list-export {--path= : Base directory} {--against= : Other directory} {--group=category : Group field} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export changed scaffold count-by groups between two directories';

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

        $baseCounts = $this->countBy($path, $group);
        $otherCounts = $this->countBy($against, $group);

        $keys = array_unique(array_merge(array_keys($baseCounts), array_keys($otherCounts)));
        sort($keys);

        $rows = [];

        foreach ($keys as $key) {
            $old = $baseCounts[$key] ?? 0;
            $new = $otherCounts[$key] ?? 0;

            if ($old === 0 && $new > 0) {
                $rows[] = ['group' => $key, 'status' => 'added', 'old' => 0, 'new' => $new];
            } elseif ($new === 0 && $old > 0) {
                $rows[] = ['group' => $key, 'status' => 'removed', 'old' => $old, 'new' => 0];
            } elseif ($old !== $new) {
                $rows[] = ['group' => $key, 'status' => 'changed', 'old' => $old, 'new' => $new];
            }
        }

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['group,status,old,new'];

            foreach ($rows as $row) {
                $lines[] = $row['group'].','.$row['status'].','.$row['old'].','.$row['new'];
            }

            $output = implode("\n", $lines)."\n";
        } else {
            $output = json_encode($rows, JSON_PRETTY_PRINT);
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
