<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleImportDryRun extends Command
{
    protected $signature = 'module:import-dry-run {--path= : Path to JSON or CSV catalog file}';

    protected $description = 'Simulate a catalog import without writing anything';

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

        $existingSlugs = ModuleMarketplace::query()->pluck('slug')->filter()->all();
        $existingNames = ModuleMarketplace::query()->pluck('package_name')->filter()->all();

        $new = 0;
        $updates = 0;
        $duplicates = 0;
        $seen = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $slug = (string) ($entry['slug'] ?? '');
            $name = (string) ($entry['name'] ?? $entry['package_name'] ?? '');

            if ($slug !== '' && in_array($slug, $seen, true)) {
                $duplicates++;

                continue;
            }

            if ($slug !== '') {
                $seen[] = $slug;
            }

            if ($slug !== '' && in_array($slug, $existingSlugs, true)) {
                $updates++;
            } elseif ($name !== '' && in_array($name, $existingNames, true)) {
                $updates++;
            } else {
                $new++;
            }
        }

        $this->table(
            ['Result', 'Count'],
            [
                ['New', (string) $new],
                ['Updates', (string) $updates],
                ['Duplicates in file', (string) $duplicates],
            ]
        );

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
