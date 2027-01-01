<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleChecksum extends Command
{
    protected $signature = 'module:checksum {package : Package name or slug} {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Show checksum/hash information for an app store package';

    public function handle(): int
    {
        $package = ModuleMarketplace::query()
            ->where('package_name', $this->argument('package'))
            ->orWhere('slug', $this->argument('package'))
            ->first();

        if (! $package) {
            $this->error('Package not found.');

            return self::FAILURE;
        }

        $checksum = $package->compatibility['checksum'] ?? $package->compatibility['hash'] ?? $package->compatibility['sha256'] ?? null;

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        if (! is_string($checksum) || trim($checksum) === '') {
            if ($format === 'json') {
                $this->line(json_encode(['checksum' => null]));
            } elseif ($out !== '') {
                if (is_dir($out)) {
                    $this->error('Output path is a directory.');

                    return self::FAILURE;
                }

                file_put_contents($out, json_encode(['checksum' => null], JSON_PRETTY_PRINT));

                $this->info("Report written to {$out}");
            } else {
                $this->info('No checksum known.');
            }

            return self::SUCCESS;
        }

        $value = trim($checksum);

        $payload = ['checksum' => $value];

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

        $this->line($value);

        return self::SUCCESS;
    }
}
