<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleVerifyBy extends Command
{
    protected $signature = 'module:verify-by {--group=category : Group field (category, publisher, license)} {--path= : Path to catalog JSON file}';

    protected $description = 'Count verification results grouped by a field';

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

        $group = (string) $this->option('group');

        if ($group === '') {
            $group = 'category';
        }

        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');
        $publicKeyBin = null;

        if ($publicKey !== '') {
            $decodedKey = base64_decode($publicKey, true);

            if ($decodedKey !== false && strlen($decodedKey) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                $publicKeyBin = $decodedKey;
            }
        }

        $groups = [];

        foreach ($decoded as $entry) {
            $groupValue = isset($entry[$group]) ? (string) $entry[$group] : '(none)';

            if (! isset($groups[$groupValue])) {
                $groups[$groupValue] = ['valid' => 0, 'invalid' => 0, 'unknown' => 0];
            }

            $signature = isset($entry['signature']) ? (string) $entry['signature'] : '';
            $checksum = isset($entry['checksum']) ? (string) $entry['checksum'] : '';
            $content = isset($entry['content']) ? (string) $entry['content'] : '';

            if ($signature === '' || $publicKeyBin === null) {
                $groups[$groupValue]['unknown']++;

                continue;
            }

            $signatureBin = base64_decode($signature, true);

            if ($signatureBin === false || strlen($signatureBin) !== SODIUM_CRYPTO_SIGN_BYTES) {
                $groups[$groupValue]['invalid']++;

                continue;
            }

            if ($checksum !== '' && hash('sha256', $content) !== $checksum) {
                $groups[$groupValue]['invalid']++;

                continue;
            }

            try {
                $ok = sodium_crypto_sign_verify_detached($signatureBin, $content, $publicKeyBin);
            } catch (\SodiumException $e) {
                $ok = false;
            }

            if ($ok) {
                $groups[$groupValue]['valid']++;
            } else {
                $groups[$groupValue]['invalid']++;
            }
        }

        $rows = [];

        foreach ($groups as $name => $counts) {
            $rows[] = [$name, $counts['valid'], $counts['invalid'], $counts['unknown']];
        }

        $this->table(['Group', 'Valid', 'Invalid', 'Unknown'], $rows);

        return self::SUCCESS;
    }
}
