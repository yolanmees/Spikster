<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleReseal extends Command
{
    protected $signature = 'module:reseal {--path= : Path to catalog file} {--seal= : Path to sealed sidecar} {--write : Write a fresh seal sidecar}';

    protected $description = 'Reseal a catalog file sidecar';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '' || ! File::exists($path)) {
            $this->error('Catalog file not found.');

            return self::FAILURE;
        }

        $sealPath = (string) $this->option('seal');

        if ($sealPath === '') {
            $sealPath = $path.'.seal.json';
        }

        $content = File::get($path);
        $hash = hash('sha256', (string) $content);

        $existingStatus = 'missing';

        if (File::exists($sealPath)) {
            $seal = json_decode(File::get($sealPath), true);

            if (is_array($seal) && isset($seal['sha256'])) {
                $existingStatus = hash_equals((string) $seal['sha256'], $hash) ? 'match' : 'stale';
            } else {
                $existingStatus = 'invalid';
            }
        }

        $this->table(
            ['Field', 'Value'],
            [
                ['Catalog', $path],
                ['Seal', $sealPath],
                ['Existing seal status', $existingStatus],
            ]
        );

        $write = (bool) $this->option('write');

        if (! $write) {
            if ($existingStatus === 'missing' || $existingStatus === 'invalid' || $existingStatus === 'stale') {
                $this->warn('Seal needs reseal. Run with --write to regenerate.');
            }

            return self::SUCCESS;
        }

        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');
        $keyId = (string) getenv('SPIKSTER_STORE_KEY_ID');
        $secretKey = (string) getenv('SPIKSTER_STORE_SECRET_KEY');

        if ($publicKey === '' || $keyId === '' || $secretKey === '') {
            $this->error('Signing keys not configured.');

            return self::FAILURE;
        }

        $secretKeyBin = base64_decode($secretKey, true);

        if ($secretKeyBin === false || strlen($secretKeyBin) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            $this->error('Invalid secret key.');

            return self::FAILURE;
        }

        $signature = sodium_crypto_sign_detached((string) $content, $secretKeyBin);
        $signedAt = (new \DateTimeImmutable)->format(\DateTimeInterface::ATOM);

        $sidecar = [
            'file' => basename($path),
            'sha256' => $hash,
            'key_id' => $keyId,
            'signature' => base64_encode($signature),
            'signed_at' => $signedAt,
        ];

        File::put($sealPath, (string) json_encode($sidecar, JSON_PRETTY_PRINT));

        $this->info('Resealed sidecar written to '.$sealPath);

        return self::SUCCESS;
    }
}
