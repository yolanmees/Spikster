<?php

namespace App\Console\Commands;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class SecuritySummary extends Command
{
    protected $signature = 'security:summary {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Show a read only security summary (counts only)';

    public function handle(): int
    {
        $preflightMissing = 0;

        foreach (['APP_KEY', 'DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $key) {
            if (getenv($key) === false || getenv($key) === '') {
                $preflightMissing++;
            }
        }

        foreach (['pdo', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'bcmath'] as $ext) {
            if (! extension_loaded($ext)) {
                $preflightMissing++;
            }
        }

        foreach (['storage', 'bootstrap/cache'] as $dir) {
            if (! is_dir(base_path($dir)) || ! is_writable(base_path($dir))) {
                $preflightMissing++;
            }
        }

        $directory = storage_path('app/module-manifests');
        $manifestTotal = 0;
        $manifestInvalid = 0;

        if (File::isDirectory($directory)) {
            foreach (File::glob(rtrim($directory, '/').'/*.json') as $file) {
                $manifestTotal++;
                $contents = File::get($file);
                $manifest = json_decode((string) $contents, true);

                if (! is_array($manifest)) {
                    $manifestInvalid++;

                    continue;
                }

                $required = ['package_name', 'display_name', 'version', 'author'];

                foreach ($required as $field) {
                    if (! isset($manifest[$field]) || (is_string($manifest[$field]) && trim($manifest[$field]) === '')) {
                        $manifestInvalid++;

                        continue 2;
                    }
                }
            }
        }

        $integrityModules = 0;

        foreach (Module::query()->where('is_installed', true)->get() as $module) {
            $path = base_path('Modules/'.str_replace(' ', '', (string) $module->name));

            if (File::isDirectory($path)) {
                $integrityModules++;
            }
        }

        $outdatedCount = 0;

        foreach (Module::query()->where('is_installed', true)->get() as $module) {
            $package = ModuleMarketplace::query()
                ->where('slug', $module->alias)
                ->orWhere('package_name', $module->alias)
                ->first();

            if ($package && $package->version && $module->version
                && version_compare($package->version, (string) $module->version, '>')) {
                $outdatedCount++;
            }
        }

        $verifyIssues = 0;
        $checksums = 0;

        foreach (ModuleMarketplace::query()->get() as $package) {
            $compat = $package->compatibility ?? [];
            $signature = $compat['signature'] ?? $compat['signed'] ?? null;
            $checksum = $compat['checksum'] ?? $compat['hash'] ?? $compat['sha256'] ?? null;

            if (is_string($checksum) && trim($checksum) !== '') {
                $checksums++;
            }

            $status = 'unknown';

            if (is_array($signature) && isset($signature['verified']) && $signature['verified'] === true) {
                $status = 'valid';
            } elseif (is_array($signature) && isset($signature['verified']) && $signature['verified'] === false) {
                $status = 'invalid';
            } elseif (is_string($checksum) && trim($checksum) !== '') {
                $status = 'valid';
            }

            if ($status !== 'valid') {
                $verifyIssues++;
            }
        }

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = [
            'preflight_missing' => $preflightMissing,
            'manifests_total' => $manifestTotal,
            'manifests_invalid' => $manifestInvalid,
            'integrity_modules' => $integrityModules,
            'outdated_modules' => $outdatedCount,
            'verify_issues' => $verifyIssues,
            'checksum_entries' => $checksums,
        ];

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

        $this->table(
            ['Category', 'Count'],
            [
                ['Preflight missing', $preflightMissing],
                ['Manifests total', $manifestTotal],
                ['Manifests invalid', $manifestInvalid],
                ['Integrity modules', $integrityModules],
                ['Outdated modules', $outdatedCount],
                ['Verification issues', $verifyIssues],
                ['Checksum entries', $checksums],
            ]
        );

        return self::SUCCESS;
    }
}
