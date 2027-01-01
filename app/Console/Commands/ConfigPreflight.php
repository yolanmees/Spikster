<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ConfigPreflight extends Command
{
    protected $signature = 'config:preflight {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Check required config/env keys and PHP extensions (read only, no values shown)';

    /** @var array<int, string> */
    protected array $requiredEnv = [
        'APP_KEY',
        'DB_HOST',
        'DB_DATABASE',
        'DB_USERNAME',
        'DB_PASSWORD',
    ];

    /** @var array<int, string> */
    protected array $requiredExtensions = [
        'pdo',
        'mbstring',
        'openssl',
        'tokenizer',
        'xml',
        'ctype',
        'json',
        'bcmath',
    ];

    /** @var array<int, string> */
    protected array $requiredDirs = [
        'storage',
        'bootstrap/cache',
    ];

    public function handle(): int
    {
        $missing = 0;

        $envReport = [];
        $extReport = [];
        $dirReport = [];

        foreach ($this->requiredEnv as $key) {
            $present = getenv($key) !== false && getenv($key) !== '';

            if (! $present) {
                $missing++;
            }

            $envReport[] = ['name' => $key, 'status' => $present ? 'present' : 'missing'];
        }

        foreach ($this->requiredExtensions as $ext) {
            $loaded = extension_loaded($ext);

            if (! $loaded) {
                $missing++;
            }

            $extReport[] = ['name' => $ext, 'status' => $loaded ? 'loaded' : 'missing'];
        }

        foreach ($this->requiredDirs as $dir) {
            $path = base_path($dir);
            $writable = is_dir($path) && is_writable($path);

            if (! $writable) {
                $missing++;
            }

            $dirReport[] = ['name' => $dir, 'status' => $writable ? 'writable' : 'not writable'];
        }

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = [
            'missing' => $missing,
            'env' => $envReport,
            'extensions' => $extReport,
            'directories' => $dirReport,
        ];

        if ($out !== '') {
            if (is_dir($out)) {
                $this->error('Output path is a directory.');

                return self::FAILURE;
            }

            file_put_contents($out, json_encode($payload, JSON_PRETTY_PRINT));

            $this->info("Report written to {$out}");

            return $missing > 0 ? self::FAILURE : self::SUCCESS;
        }

        if ($format === 'json') {
            $this->line(json_encode($payload));

            return $missing > 0 ? self::FAILURE : self::SUCCESS;
        }

        $this->info('Environment keys:');
        $this->table(['Key', 'Status'], array_map(fn (array $r): array => [$r['name'], $r['status']], $envReport));

        $this->info('PHP extensions:');
        $this->table(['Extension', 'Status'], array_map(fn (array $r): array => [$r['name'], $r['status']], $extReport));

        $this->info('Directories:');
        $this->table(['Directory', 'Status'], array_map(fn (array $r): array => [$r['name'], $r['status']], $dirReport));

        if ($missing > 0) {
            $this->error("Preflight failed: {$missing} issue(s) found.");

            return self::FAILURE;
        }

        $this->info('Preflight passed.');

        return self::SUCCESS;
    }
}
