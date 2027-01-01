<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ConfigPreflight extends Command
{
    protected $signature = 'config:preflight';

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

        $rows = [];

        foreach ($this->requiredEnv as $key) {
            $present = getenv($key) !== false && getenv($key) !== '';

            if (! $present) {
                $missing++;
            }

            $rows[] = [$key, $present ? 'present' : 'missing'];
        }

        $this->info('Environment keys:');
        $this->table(['Key', 'Status'], $rows);

        $extRows = [];

        foreach ($this->requiredExtensions as $ext) {
            $loaded = extension_loaded($ext);

            if (! $loaded) {
                $missing++;
            }

            $extRows[] = [$ext, $loaded ? 'loaded' : 'missing'];
        }

        $this->info('PHP extensions:');
        $this->table(['Extension', 'Status'], $extRows);

        $dirRows = [];

        foreach ($this->requiredDirs as $dir) {
            $path = base_path($dir);
            $writable = is_dir($path) && is_writable($path);

            if (! $writable) {
                $missing++;
            }

            $dirRows[] = [$dir, $writable ? 'writable' : 'not writable'];
        }

        $this->info('Directories:');
        $this->table(['Directory', 'Status'], $dirRows);

        if ($missing > 0) {
            $this->error("Preflight failed: {$missing} issue(s) found.");

            return self::FAILURE;
        }

        $this->info('Preflight passed.');

        return self::SUCCESS;
    }
}
