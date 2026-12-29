<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleVerifyFile extends Command
{
    protected $signature = 'module:verify-file {--path= : Path to catalog file} {--sig= : Path to detached signature file}';

    protected $description = 'Verify a detached signature for a catalog file';

    public function handle(): int
    {
        $path = (string) $this->option('path');
        $sigPath = (string) $this->option('sig');

        if ($path === '' || ! File::exists($path)) {
            $this->error('Catalog file not found.');

            return self::FAILURE;
        }

        if ($sigPath === '') {
            $sigPath = $path.'.sig';
        }

        if (! File::exists($sigPath)) {
            $this->error('Signature file not found.');

            return self::FAILURE;
        }

        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');

        if ($publicKey === '') {
            $this->error('Public key not configured. Set SPIKSTER_STORE_PUBLIC_KEY.');

            return self::FAILURE;
        }

        $publicKeyBin = base64_decode($publicKey, true);

        if ($publicKeyBin === false || strlen($publicKeyBin) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            $this->error('Invalid public key.');

            return self::FAILURE;
        }

        $signature = trim(File::get($sigPath));
        $signatureBin = base64_decode($signature, true);

        if ($signatureBin === false || strlen($signatureBin) !== SODIUM_CRYPTO_SIGN_BYTES) {
            $this->error('Invalid signature.');

            return self::FAILURE;
        }

        $content = File::get($path);

        try {
            $valid = sodium_crypto_sign_verify_detached($signatureBin, $content, $publicKeyBin);
        } catch (\SodiumException $e) {
            $valid = false;
        }

        $this->table(
            ['Field', 'Value'],
            [
                ['File', $path],
                ['Signature', $sigPath],
                ['Status', $valid ? 'valid' : 'invalid'],
            ]
        );

        return self::SUCCESS;
    }
}
