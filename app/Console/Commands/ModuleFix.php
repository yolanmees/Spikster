<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleFix extends Command
{
    protected $signature = 'module:fix {--path= : Path to JSON or CSV catalog file} {--write : Write fixes back to the file}';

    protected $description = 'Apply safe fixes to a catalog file';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '' || ! File::exists($path)) {
            $this->error('File not found.');

            return self::FAILURE;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        $entries = match ($extension) {
            'json' => $this->readJson($path),
            'csv' => $this->readCsv($path),
            default => null,
        };

        if ($entries === null) {
            $this->error('Unsupported file type. Use JSON or CSV.');

            return self::FAILURE;
        }

        $fixes = [];
        $seen = [];
        $fixedEntries = [];

        foreach ($entries as $index => $entry) {
            if (! is_array($entry)) {
                $fixedEntries[] = $entry;

                continue;
            }

            foreach ($entry as $key => $value) {
                if (is_string($value)) {
                    $trimmed = trim($value);

                    if ($trimmed !== $value) {
                        $fixes[] = sprintf('#%d: trimmed %s', $index + 1, $key);
                    }

                    $entry[$key] = $trimmed;
                }
            }

            if (isset($entry['version']) && is_string($entry['version']) && str_starts_with($entry['version'], 'v')) {
                $fixes[] = sprintf('#%d: removed leading v from version', $index + 1);
                $entry['version'] = substr($entry['version'], 1);
            }

            $slug = (string) ($entry['slug'] ?? '');

            if ($slug !== '' && in_array($slug, $seen, true)) {
                $fixes[] = sprintf('#%d: removed duplicate slug %s', $index + 1, $slug);

                continue;
            }

            if ($slug !== '') {
                $seen[] = $slug;
            }

            $fixedEntries[] = $entry;
        }

        if ($fixes === []) {
            $this->info('No fixes needed.');

            return self::SUCCESS;
        }

        $this->table(['Fix'], array_map(static fn (string $fix): array => [$fix], $fixes));

        if ($this->option('write')) {
            if ($extension === 'json') {
                File::put($path, json_encode($fixedEntries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL);
            } else {
                $handle = fopen($path, 'w');

                if (is_resource($handle)) {
                    if (count($fixedEntries) > 0) { // @phpstan-ignore greater.alwaysTrue
                        fputcsv($handle, array_keys($fixedEntries[0]));

                        foreach ($fixedEntries as $row) {
                            fputcsv($handle, array_values($row));
                        }
                    }

                    fclose($handle);
                }
            }

            $this->info(sprintf('Applied %d fix(es) to %s.', count($fixes), $path));
        } else {
            $this->info('Dry run. Use --write to apply fixes.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, mixed>|null
     */
    private function readJson(string $path): ?array
    {
        $decoded = json_decode(File::get($path), true);

        if (! is_array($decoded)) {
            return null;
        }

        return array_is_list($decoded) ? $decoded : [$decoded];
    }

    /**
     * @return array<int, array<string, string>>|null
     */
    private function readCsv(string $path): ?array
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            return null;
        }

        $header = fgetcsv($handle);

        if (! is_array($header)) {
            fclose($handle);

            return null;
        }

        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) === 1 && $row[0] === null) {
                continue;
            }

            $combined = [];

            foreach ($header as $index => $key) {
                if (is_string($key)) {
                    $combined[$key] = isset($row[$index]) && is_string($row[$index]) ? $row[$index] : ''; // @phpstan-ignore booleanAnd.rightAlwaysTrue
                }
            }

            $rows[] = $combined;
        }

        fclose($handle);

        return $rows;
    }
}
