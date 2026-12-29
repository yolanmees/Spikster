<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleImportCheck extends Command
{
    protected $signature = 'module:import-check {--path= : Path to JSON or CSV catalog file}';

    protected $description = 'Validate a catalog import file without writing anything';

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

        $valid = 0;
        $invalid = 0;
        $issues = [];

        foreach ($entries as $index => $entry) {
            if (! is_array($entry)) {
                $invalid++;
                $issues[] = [sprintf('#%d', $index + 1), 'not an object'];

                continue;
            }

            $missing = [];

            foreach (['name', 'slug', 'version'] as $field) {
                if (blank($entry[$field] ?? null)) {
                    $missing[] = $field;
                }
            }

            if ($missing === []) {
                $valid++;
            } else {
                $invalid++;
                $issues[] = [sprintf('#%d', $index + 1), implode(', ', $missing)];
            }
        }

        $this->info(sprintf('Valid: %d, Invalid: %d', $valid, $invalid));

        if ($issues !== []) {
            $this->table(['Entry', 'Missing fields'], $issues);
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
