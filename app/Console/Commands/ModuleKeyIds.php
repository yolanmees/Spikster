<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ModuleKeyIds extends Command
{
    protected $signature = 'module:key-ids';

    protected $description = 'Show configured signing key ids and public key fingerprints';

    public function handle(): int
    {
        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');
        $keyId = (string) getenv('SPIKSTER_STORE_KEY_ID');

        if ($publicKey === '' || $keyId === '') {
            $this->error('Signing keys not configured. Set SPIKSTER_STORE_PUBLIC_KEY and SPIKSTER_STORE_KEY_ID.');

            return self::FAILURE;
        }

        $publicKeyBin = base64_decode($publicKey, true);

        if ($publicKeyBin === false || strlen($publicKeyBin) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            $this->error('Invalid public key.');

            return self::FAILURE;
        }

        $fingerprint = hash('sha256', $publicKeyBin);

        $this->table(
            ['Key ID', 'Fingerprint'],
            [[$keyId, $fingerprint]]
        );

        return self::SUCCESS;
    }
}
