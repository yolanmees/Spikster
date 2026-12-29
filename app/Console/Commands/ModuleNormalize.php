<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleNormalize extends Command
{
    protected $signature = 'module:normalize {--path= : Path to JSON or CSV catalog file} {--write : Write normalized output back to the file}';

    protected $description = 'Normalize slugs and remove duplicate slugs in a catalog file';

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

        $changes = [];
        $seen = [];
        $normalized = [];

        foreach ($entries as $index => $entry) {
            if (! is_array($entry)) {
                $normalized[] = $entry;

                continue;
            }

            if (isset($entry['slug']) && is_string($entry['slug'])) {
                $original = $entry['slug'];
                $slug = strtolower(trim($original));
                $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? $slug;
                $slug = trim($slug, '-');

                if ($slug !== $original) {
                    $changes[] = sprintf('#%d: normalized slug "%s" to "%s"', $index + 1, $original, $slug);
                }

                $entry['slug'] = $slug;

                if ($slug !== '' && in_array($slug, $seen, true)) {
                    $changes[] = sprintf('#%d: removed duplicate slug %s', $index + 1, $slug);

                    continue;
                }

                if ($slug !== '') {
                    $seen[] = $slug;
                }
            }

            $normalized[] = $entry;
        }

        if ($changes === []) {
            $this->info('No changes needed.');

            return self::SUCCESS;
        }

        $this->table(['Change'], array_map(static fn (string $change): array => [$change], $changes));

        if ($this->option('write')) {
            if ($extension === 'json') {
                File::put($path, json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL);
            } else {
                $handle = fopen($path, 'w');

                if (is_resource($handle)) {
                    if (count($normalized) > 0) { // @phpstan-ignore greater.alwaysTrue
                        fputcsv($handle, array_keys($normalized[0]));

                        foreach ($normalized as $row) {
                            fputcsv($handle, array_values($row));
                        }
                    }

                    fclose($handle);
                }
            }

            $this->info(sprintf('Applied %d change(s) to %s.', count($changes), $path));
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
