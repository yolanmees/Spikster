<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ManifestDiff extends Command
{
    protected $signature = 'manifest:diff {first : Path to first manifest} {second : Path to second manifest} {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Show differences between two module manifests (read only, secrets masked)';

    public function handle(): int
    {
        $first = (string) $this->argument('first');
        $second = (string) $this->argument('second');

        foreach ([$first, $second] as $path) {
            if (! is_file($path) || ! is_readable($path)) {
                $this->error("Manifest file not found or not readable: {$path}");

                return self::FAILURE;
            }
        }

        $a = json_decode((string) file_get_contents($first), true);
        $b = json_decode((string) file_get_contents($second), true);

        if (! is_array($a) || ! is_array($b)) {
            $this->error('Both manifests must contain a JSON object.');

            return self::FAILURE;
        }

        $keys = array_values(array_unique(array_merge(array_keys($a), array_keys($b))));
        sort($keys);

        $secretKeys = ['key', 'token', 'secret', 'password', 'private_key', 'api_key'];

        $rows = [];
        $diffs = [];

        foreach ($keys as $key) {
            if (! is_string($key)) {
                continue;
            }

            $lower = strtolower($key);

            foreach ($secretKeys as $secret) {
                if (str_contains($lower, $secret)) {
                    continue 2;
                }
            }

            $inA = array_key_exists($key, $a);
            $inB = array_key_exists($key, $b);

            $valueA = $inA ? $this->stringify($a[$key]) : '(missing)';
            $valueB = $inB ? $this->stringify($b[$key]) : '(missing)';

            if ($valueA !== $valueB) {
                $rows[] = [$key, $valueA, $valueB];
                $diffs[] = ['field' => $key, 'first' => $valueA, 'second' => $valueB];
            }
        }

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = ['diffs' => $diffs];

        if (empty($rows)) {
            if ($format === 'json') {
                $this->line(json_encode($payload));
            } elseif ($out !== '') {
                if (is_dir($out)) {
                    $this->error('Output path is a directory.');

                    return self::FAILURE;
                }

                file_put_contents($out, json_encode($payload, JSON_PRETTY_PRINT));

                $this->info("Report written to {$out}");
            } else {
                $this->info('Manifests are identical.');
            }

            return self::SUCCESS;
        }

        if ($out !== '') {
            if (is_dir($out)) {
                $this->error('Output path is a directory.');

                return self::FAILURE;
            }

            file_put_contents($out, json_encode($payload, JSON_PRETTY_PRINT));

            $this->info("Report written to {$out}");

            return self::SUCCESS;
        }

        if ($format === 'json') {
            $this->line(json_encode($payload));

            return self::SUCCESS;
        }

        $this->table(['Field', 'First', 'Second'], $rows);

        return self::SUCCESS;
    }

    private function stringify(mixed $value): string
    {
        if (is_array($value)) {
            return json_encode($value) ?: '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value === null) {
            return 'null';
        }

        return (string) $value;
    }
}
