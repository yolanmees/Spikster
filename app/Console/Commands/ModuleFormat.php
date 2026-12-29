<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleFormat extends Command
{
    protected $signature = 'module:format {--path= : Path to JSON catalog file} {--in-place : Write formatted output back to the file}';

    protected $description = 'Format a catalog JSON file';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '' || ! File::exists($path)) {
            $this->error('File not found.');

            return self::FAILURE;
        }

        $decoded = json_decode(File::get($path), true);

        if (! is_array($decoded)) {
            $this->error('Invalid JSON.');

            return self::FAILURE;
        }

        if (array_is_list($decoded)) {
            usort($decoded, static function (array $a, array $b): int {
                return strcmp((string) ($a['slug'] ?? ''), (string) ($b['slug'] ?? ''));
            });
        }

        $output = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($output === false) {
            $this->error('Could not encode JSON.');

            return self::FAILURE;
        }

        if ($this->option('in-place')) {
            File::put($path, $output.PHP_EOL);

            $this->info(sprintf('Formatted %s in place.', $path));

            return self::SUCCESS;
        }

        $this->line($output);

        return self::SUCCESS;
    }
}
