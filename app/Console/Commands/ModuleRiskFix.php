<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleRiskFix extends Command
{
    protected $signature = 'module:risk-fix {--write : Apply fixes} {--path= : Path to catalog JSON file}';

    protected $description = 'Fix safe risks (checksums, seals)';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/catalog.json');
        }

        if (! File::exists($path)) {
            $this->error('Catalog file not found: '.$path);

            return self::FAILURE;
        }

        $decoded = json_decode(File::get($path), true);

        if (! is_array($decoded)) {
            $this->error('Invalid catalog file.');

            return self::FAILURE;
        }

        $write = (bool) $this->option('write');

        $secretKey = (string) getenv('SPIKSTER_STORE_SECRET_KEY');
        $keyId = (string) getenv('SPIKSTER_STORE_KEY_ID');

        $hasSigning = $secretKey !== '' && $keyId !== '';

        $secretKeyBin = null;

        if ($hasSigning) {
            $decodedKey = base64_decode($secretKey, true);

            if ($decodedKey !== false && strlen($decodedKey) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
                $secretKeyBin = $decodedKey;
            } else {
                $hasSigning = false;
            }
        }

        $checksumFixes = 0;
        $sealFixes = 0;
        $skipped = 0;
        $rows = [];

        foreach ($decoded as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '(unknown)';
            $content = isset($entry['content']) ? (string) $entry['content'] : '';
            $checksum = isset($entry['checksum']) ? (string) $entry['checksum'] : '';

            $actions = [];

            if ($checksum === '') {
                $checksumFixes++;

                if ($write) {
                    $entry['checksum'] = hash('sha256', $content);
                    $actions[] = 'checksum filled';
                } else {
                    $actions[] = 'would fill checksum';
                }
            }

            $sealPath = storage_path('app/seals/'.basename($slug, '.json').'.seal.json');

            if (File::exists($sealPath)) {
                $seal = json_decode(File::get($sealPath), true);

                if (is_array($seal) && isset($seal['sha256']) && $seal['sha256'] !== hash('sha256', $content)) {
                    $sealFixes++;

                    if ($write && $hasSigning) {
                        $signature = sodium_crypto_sign_detached($content, $secretKeyBin);
                        $sidecar = [
                            'file' => basename($slug),
                            'sha256' => hash('sha256', $content),
                            'key_id' => $keyId,
                            'signature' => base64_encode($signature),
                            'signed_at' => (new \DateTimeImmutable)->format(\DateTimeInterface::ATOM),
                        ];

                        File::put($sealPath, (string) json_encode($sidecar, JSON_PRETTY_PRINT));
                        $actions[] = 'seal renewed';
                    } elseif ($write && ! $hasSigning) {
                        $skipped++;
                        $actions[] = 'seal skipped (no signing config)';
                    } else {
                        $actions[] = 'would renew seal';
                    }
                }
            }

            if (! empty($actions)) {
                $rows[] = [$slug, implode(', ', $actions)];
            }
        }

        if (empty($rows)) {
            $this->info('No safe fixes needed.');

            return self::SUCCESS;
        }

        $this->table(['Slug', 'Actions'], $rows);
        $this->info('Checksum fixes: '.$checksumFixes.' | Seal fixes: '.$sealFixes.' | Skipped: '.$skipped);

        if (! $write) {
            $this->warn('Run with --write to apply fixes.');
        }

        if ($write && ! $hasSigning) {
            $this->warn('Signing config missing; seal steps were skipped.');
        }

        return self::SUCCESS;
    }
}
