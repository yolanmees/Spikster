<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleRotateCheck extends Command
{
    protected $signature = 'module:rotate-check {--path= : Path to catalog file} {--sig= : Path to signature file}';

    protected $description = 'Check a signature for key rotation problems';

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

        $rawSig = trim(File::get($sigPath));
        $keyId = null;
        $signatureB64 = $rawSig;

        $decodedJson = json_decode($rawSig, true);

        if (is_array($decodedJson) && isset($decodedJson['signature'])) {
            $signatureB64 = (string) $decodedJson['signature'];
            $keyId = isset($decodedJson['key_id']) ? (string) $decodedJson['key_id'] : null;
        }

        $signatureBin = base64_decode($signatureB64, true);

        if ($signatureBin === false || strlen($signatureBin) !== SODIUM_CRYPTO_SIGN_BYTES) {
            $this->error('Invalid signature.');

            return self::FAILURE;
        }

        $content = File::get($path);

        $currentKeyId = (string) getenv('SPIKSTER_STORE_KEY_ID');
        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');

        $known = ($keyId === null || $keyId === '') || $keyId === $currentKeyId;

        $valid = false;

        if ($publicKey !== '') {
            $publicKeyBin = base64_decode($publicKey, true);

            if ($publicKeyBin !== false && strlen($publicKeyBin) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                try {
                    $valid = sodium_crypto_sign_verify_detached($signatureBin, $content, $publicKeyBin);
                } catch (\SodiumException $e) {
                    $valid = false;
                }
            }
        }

        $problems = [];

        if (! $known) {
            $problems[] = 'Unknown key id: '.$keyId;
        }

        if (! $valid) {
            $problems[] = 'Signature verification failed.';
        }

        $this->table(
            ['Field', 'Value'],
            [
                ['File', $path],
                ['Signature', $sigPath],
                ['Used key id', $keyId !== null && $keyId !== '' ? $keyId : '(current)'],
                ['Key known', $known ? 'yes' : 'no'],
                ['Signature valid', $valid ? 'yes' : 'no'],
                ['Problems', empty($problems) ? 'none' : implode('; ', $problems)],
            ]
        );

        if (! empty($problems)) {
            $this->error('Rotation check failed: '.implode('; ', $problems));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
