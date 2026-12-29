<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleUnseal extends Command
{
    protected $signature = 'module:unseal {--path= : Path to catalog file} {--seal= : Path to sealed sidecar}';

    protected $description = 'Verify a sealed sidecar against a catalog file';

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

        if (! File::exists($sealPath)) {
            $this->error('Seal file not found.');

            return self::FAILURE;
        }

        $seal = json_decode(File::get($sealPath), true);

        if (! is_array($seal)) {
            $this->error('Invalid seal file.');

            return self::FAILURE;
        }

        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');
        $currentKeyId = (string) getenv('SPIKSTER_STORE_KEY_ID');

        $content = File::get($path);
        $hash = hash('sha256', (string) $content);

        // sha256 check
        $shaStatus = 'unknown';

        if (isset($seal['sha256'])) {
            $shaStatus = hash_equals((string) $seal['sha256'], $hash) ? 'ok' : 'failed';
        }

        // key id check
        $keyStatus = 'unknown';

        if (isset($seal['key_id'])) {
            $keyStatus = ((string) $seal['key_id'] === $currentKeyId) ? 'ok' : 'failed';
        }

        // signature check
        $sigStatus = 'unknown';

        if (isset($seal['signature']) && $publicKey !== '') {
            $publicKeyBin = base64_decode($publicKey, true);
            $signatureBin = base64_decode((string) $seal['signature'], true);

            if ($publicKeyBin !== false && strlen($publicKeyBin) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                && $signatureBin !== false && strlen($signatureBin) === SODIUM_CRYPTO_SIGN_BYTES) {
                try {
                    $valid = sodium_crypto_sign_verify_detached($signatureBin, (string) $content, $publicKeyBin);
                    $sigStatus = $valid ? 'ok' : 'failed';
                } catch (\SodiumException $e) {
                    $sigStatus = 'failed';
                }
            }
        }

        $this->table(
            ['Check', 'Status'],
            [
                ['SHA256 match', $shaStatus],
                ['Key ID known', $keyStatus],
                ['Signature valid', $sigStatus],
            ]
        );

        if ($shaStatus === 'failed' || $keyStatus === 'failed' || $sigStatus === 'failed') {
            $this->error('Unseal check failed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
