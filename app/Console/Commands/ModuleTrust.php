<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleTrust extends Command
{
    protected $signature = 'module:trust {package? : Path to package directory or file}';

    protected $description = 'Show a trust summary for a package';

    public function handle(): int
    {
        $package = (string) ($this->argument('package') ?? '');

        if ($package === '') {
            $cwd = getcwd();
            $package = $cwd !== false ? $cwd : '';
        }

        if (! File::exists($package)) {
            $this->error('Package not found: '.$package);

            return self::FAILURE;
        }

        $manifestPath = $package;

        if (File::isDirectory($package)) {
            foreach (['module.json', 'package.json', 'composer.json'] as $name) {
                $candidate = $package.DIRECTORY_SEPARATOR.$name;

                if (File::exists($candidate)) {
                    $manifestPath = $candidate;
                    break;
                }
            }
        }

        $manifest = [];

        if (File::exists($manifestPath) && str_ends_with($manifestPath, '.json')) {
            $decoded = json_decode(File::get($manifestPath), true);

            if (is_array($decoded)) {
                $manifest = $decoded;
            }
        }

        $keyId = isset($manifest['key_id']) ? (string) $manifest['key_id'] : null;
        $signature = isset($manifest['signature']) ? (string) $manifest['signature'] : null;
        $checksum = isset($manifest['checksum']) ? (string) $manifest['checksum'] : null;
        $contentChecksum = null;

        $targetFile = File::isDirectory($package) ? null : $package;

        if ($targetFile !== null && File::exists($targetFile)) {
            $contentChecksum = hash_file('sha256', $targetFile);
        }

        $currentKeyId = (string) getenv('SPIKSTER_STORE_KEY_ID');
        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');

        $keyKnown = $keyId === null || $keyId === '' || $keyId === $currentKeyId;

        $signatureValid = 'unknown';

        if ($signature !== null && $signature !== '' && $publicKey !== '') {
            $publicKeyBin = base64_decode($publicKey, true);
            $signatureBin = base64_decode($signature, true);

            if ($publicKeyBin !== false && strlen($publicKeyBin) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                && $signatureBin !== false && strlen($signatureBin) === SODIUM_CRYPTO_SIGN_BYTES) {
                $content = File::isDirectory($package) ? '' : File::get($package);

                try {
                    $valid = sodium_crypto_sign_verify_detached($signatureBin, $content, $publicKeyBin);
                    $signatureValid = $valid ? 'valid' : 'invalid';
                } catch (\SodiumException $e) {
                    $signatureValid = 'invalid';
                }
            }
        }

        $checksumMatch = 'n/a';

        if ($checksum !== null && $checksum !== '') {
            if ($contentChecksum !== null) {
                $checksumMatch = hash_equals($checksum, (string) $contentChecksum) ? 'match' : 'mismatch';
            } else {
                $checksumMatch = 'not verifiable';
            }
        }

        $this->table(
            ['Field', 'Value'],
            [
                ['Package', $package],
                ['Key ID', $keyId !== null && $keyId !== '' ? $keyId : '(not recorded)'],
                ['Key known in config', $keyKnown ? 'yes' : 'no'],
                ['Signature', $signatureValid],
                ['Checksum present', $checksum !== null && $checksum !== '' ? 'yes' : 'no'],
                ['Checksum match', $checksumMatch],
            ]
        );

        return self::SUCCESS;
    }
}
