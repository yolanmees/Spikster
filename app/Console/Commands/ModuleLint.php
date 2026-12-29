<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleLint extends Command
{
    protected $signature = 'module:lint {--path= : Path to JSON or CSV catalog file}';

    protected $description = 'Lint a catalog import file for content issues';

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

        $issues = [];
        $seenSlugs = [];
        $seenNames = [];

        foreach ($entries as $index => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $slug = (string) ($entry['slug'] ?? '');
            $name = (string) ($entry['name'] ?? $entry['package_name'] ?? '');
            $version = (string) ($entry['version'] ?? '');

            if ($slug !== '' && in_array($slug, $seenSlugs, true)) {
                $issues[] = [sprintf('#%d', $index + 1), $slug ?: '-', 'duplicate slug'];
            }

            if ($name !== '' && in_array($name, $seenNames, true)) {
                $issues[] = [sprintf('#%d', $index + 1), $slug ?: '-', 'duplicate name'];
            }

            if ($slug !== '') {
                $seenSlugs[] = $slug;
            }

            if ($name !== '') {
                $seenNames[] = $name;
            }

            foreach (['homepage', 'repository', 'documentation', 'support'] as $field) {
                $value = $entry[$field] ?? null;

                if (is_string($value) && trim($value) !== '' && ! filter_var(trim($value), FILTER_VALIDATE_URL)) {
                    $issues[] = [sprintf('#%d', $index + 1), $slug ?: '-', sprintf('invalid %s URL', $field)];
                }
            }

            if ($version !== '' && ! preg_match('/^\d+(\.\d+){0,3}(-[A-Za-z0-9.]+)?$/', $version)) {
                $issues[] = [sprintf('#%d', $index + 1), $slug ?: '-', 'invalid version format'];
            }
        }

        if ($issues === []) {
            $this->info('No lint issues found.');

            return self::SUCCESS;
        }

        $this->table(['Entry', 'Slug', 'Issue'], $issues);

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
