<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSealSync extends Command
{
    protected $signature = 'module:seal-sync {--path= : Directory containing seal sidecars} {--write : Apply sync}';

    protected $description = 'Sync seal sidecars with catalog files';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/seals');
        }

        if (! File::isDirectory($path)) {
            $this->error('Seal directory not found: '.$path);

            return self::FAILURE;
        }

        $files = File::files($path);

        $sealFiles = [];
        $catalogFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.seal.json')) {
                $sealFiles[] = $file->getPathname();
            } elseif (str_ends_with($file->getFilename(), '.catalog')) {
                $catalogFiles[] = $file->getPathname();
            }
        }

        $secretKey = (string) getenv('SPIKSTER_STORE_SECRET_KEY');
        $keyId = (string) getenv('SPIKSTER_STORE_KEY_ID');

        $secretKeyBin = null;
        $hasSigning = false;

        if ($secretKey !== '' && $keyId !== '') {
            $decoded = base64_decode($secretKey, true);

            if ($decoded !== false && strlen($decoded) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
                $secretKeyBin = $decoded;
                $hasSigning = true;
            }
        }

        $write = (bool) $this->option('write');

        $missing = 0;
        $changed = 0;
        $orphan = 0;
        $ok = 0;
        $rows = [];

        foreach ($catalogFiles as $catalogFile) {
            $sealFile = $catalogFile.'.seal.json';
            $content = (string) File::get($catalogFile);
            $hash = hash('sha256', $content);

            if (! File::exists($sealFile)) {
                $missing++;

                if ($write && $hasSigning) {
                    $signature = sodium_crypto_sign_detached($content, $secretKeyBin);
                    $sidecar = [
                        'file' => basename($catalogFile),
                        'sha256' => $hash,
                        'key_id' => $keyId,
                        'signature' => base64_encode($signature),
                        'signed_at' => (new \DateTimeImmutable)->format(\DateTimeInterface::ATOM),
                    ];
                    File::put($sealFile, (string) json_encode($sidecar, JSON_PRETTY_PRINT));
                    $rows[] = [basename($sealFile), 'created'];
                } else {
                    $rows[] = [basename($sealFile), 'missing'];
                }
            } else {
                $seal = json_decode(File::get($sealFile), true);

                if (is_array($seal) && isset($seal['sha256']) && $seal['sha256'] !== $hash) {
                    $changed++;

                    if ($write && $hasSigning) {
                        $signature = sodium_crypto_sign_detached($content, $secretKeyBin);
                        $sidecar = [
                            'file' => basename($catalogFile),
                            'sha256' => $hash,
                            'key_id' => $keyId,
                            'signature' => base64_encode($signature),
                            'signed_at' => (new \DateTimeImmutable)->format(\DateTimeInterface::ATOM),
                        ];
                        File::put($sealFile, (string) json_encode($sidecar, JSON_PRETTY_PRINT));
                        $rows[] = [basename($sealFile), 'renewed'];
                    } else {
                        $rows[] = [basename($sealFile), 'changed'];
                    }
                } else {
                    $ok++;
                    $rows[] = [basename($sealFile), 'ok'];
                }
            }
        }

        foreach ($sealFiles as $sealFile) {
            $base = substr($sealFile, 0, -strlen('.seal.json'));
            $catalogFile = $base;

            if (in_array($catalogFile, $catalogFiles, true)) {
                continue;
            }

            // orphan: no catalog file
            $orphan++;

            if ($write) {
                File::delete($sealFile);
                $rows[] = [basename($sealFile), 'deleted (orphan)'];
            } else {
                $rows[] = [basename($sealFile), 'orphan'];
            }
        }

        $this->table(['Seal', 'Status'], $rows);
        $this->info('OK: '.$ok.' | Missing: '.$missing.' | Changed: '.$changed.' | Orphan: '.$orphan);

        if (! $write) {
            $this->warn('Run with --write to apply sync.');
        }

        if ($write && ! $hasSigning) {
            $this->warn('Signing config missing; seal write steps were skipped.');
        }

        return self::SUCCESS;
    }
}
