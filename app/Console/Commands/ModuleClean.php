<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleClean extends Command
{
    protected $signature = 'module:clean {--path= : Path to JSON or CSV catalog file} {--write : Write cleaned output back to the file}';

    protected $description = 'Clean a catalog file by removing empty or unnamed entries';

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

        $removed = 0;
        $cleaned = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                $removed++;

                continue;
            }

            $slug = trim((string) ($entry['slug'] ?? ''));
            $name = trim((string) ($entry['name'] ?? $entry['package_name'] ?? ''));

            if ($slug === '' && $name === '') {
                $removed++;

                continue;
            }

            $cleaned[] = array_filter($entry, static fn ($value): bool => $value !== '' && $value !== null);
        }

        if ($removed === 0) {
            $this->info('No entries to clean.');

            return self::SUCCESS;
        }

        $this->info(sprintf('Would remove %d entr%s.', $removed, $removed === 1 ? 'y' : 'ies'));

        if ($this->option('write')) {
            if ($extension === 'json') {
                File::put($path, json_encode($cleaned, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL);
            } else {
                $handle = fopen($path, 'w');

                if (is_resource($handle)) {
                    if ($cleaned !== []) {
                        fputcsv($handle, array_keys($cleaned[0]));

                        foreach ($cleaned as $row) {
                            fputcsv($handle, array_values($row));
                        }
                    }

                    fclose($handle);
                }
            }

            $this->info(sprintf('Cleaned %s.', $path));
        } else {
            $this->info('Dry run. Use --write to apply changes.');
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
