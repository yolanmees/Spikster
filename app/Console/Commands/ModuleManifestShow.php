<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ModuleManifestShow extends Command
{
    protected $signature = 'module:manifest-show {file : Path to a module manifest JSON file} {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Show module manifest fields (read only, secrets masked)';

    public function handle(): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Manifest file not found or not readable: {$path}");

            return self::FAILURE;
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            $this->error("Could not read manifest file: {$path}");

            return self::FAILURE;
        }

        $manifest = json_decode($contents, true);

        if (! is_array($manifest)) {
            $this->error('Manifest must contain a JSON object.');

            return self::FAILURE;
        }

        $secretKeys = ['key', 'token', 'secret', 'password', 'private_key', 'api_key'];

        $rows = [];
        $report = [];

        foreach ($manifest as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            $lower = strtolower($key);

            foreach ($secretKeys as $secret) {
                if (str_contains($lower, $secret)) {
                    $value = '***';
                    break;
                }
            }

            if (is_array($value)) {
                $value = json_encode($value);
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif ($value === null) {
                $value = 'null';
            } else {
                $value = (string) $value;
            }

            $rows[] = [$key, $value];
            $report[$key] = $value;
        }

        usort($rows, fn (array $a, array $b): int => strcmp((string) $a[0], (string) $b[0]));

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        if ($out !== '') {
            if (is_dir($out)) {
                $this->error('Output path is a directory.');

                return self::FAILURE;
            }

            file_put_contents($out, json_encode($report, JSON_PRETTY_PRINT));

            $this->info("Report written to {$out}");

            return self::SUCCESS;
        }

        if ($format === 'json') {
            $this->line(json_encode($report));

            return self::SUCCESS;
        }

        $this->table(['Field', 'Value'], $rows);

        return self::SUCCESS;
    }
}
