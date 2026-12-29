<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSeal extends Command
{
    protected $signature = 'module:seal {--path= : Path to catalog file} {--out= : Output sidecar path}';

    protected $description = 'Write a sealed JSON sidecar for a catalog file';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '' || ! File::exists($path)) {
            $this->error('Catalog file not found.');

            return self::FAILURE;
        }

        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');
        $keyId = (string) getenv('SPIKSTER_STORE_KEY_ID');

        if ($publicKey === '' || $keyId === '') {
            $this->error('Signing keys not configured. Set SPIKSTER_STORE_PUBLIC_KEY and SPIKSTER_STORE_KEY_ID.');

            return self::FAILURE;
        }

        $secretKey = (string) getenv('SPIKSTER_STORE_SECRET_KEY');

        if ($secretKey === '') {
            $this->error('Secret key not configured. Set SPIKSTER_STORE_SECRET_KEY.');

            return self::FAILURE;
        }

        $secretKeyBin = base64_decode($secretKey, true);

        if ($secretKeyBin === false || strlen($secretKeyBin) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            $this->error('Invalid secret key.');

            return self::FAILURE;
        }

        $content = File::get($path);
        $hash = hash('sha256', (string) $content);
        $signature = sodium_crypto_sign_detached($content, $secretKeyBin);
        $signedAt = (new \DateTimeImmutable)->format(\DateTimeInterface::ATOM);

        $sidecar = [
            'file' => basename($path),
            'sha256' => $hash,
            'key_id' => $keyId,
            'signature' => base64_encode($signature),
            'signed_at' => $signedAt,
        ];

        $out = (string) $this->option('out');

        if ($out === '') {
            $out = $path.'.seal.json';
        }

        File::put($out, (string) json_encode($sidecar, JSON_PRETTY_PRINT));

        $this->info('Sealed sidecar written to '.$out);

        return self::SUCCESS;
    }
}
