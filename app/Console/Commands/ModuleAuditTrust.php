<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleAuditTrust extends Command
{
    protected $signature = 'module:audit-trust {--group=category : Group field (category, publisher, license)} {--path= : Path to catalog JSON file}';

    protected $description = 'Audit trust per group';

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
        $currentKeyId = (string) getenv('SPIKSTER_STORE_KEY_ID');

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
                $groups[$groupValue] = ['trusted' => 0, 'partial' => 0, 'untrusted' => 0];
            }

            $keyId = isset($entry['key_id']) ? (string) $entry['key_id'] : '';
            $signature = isset($entry['signature']) ? (string) $entry['signature'] : '';
            $checksum = isset($entry['checksum']) ? (string) $entry['checksum'] : '';
            $content = isset($entry['content']) ? (string) $entry['content'] : '';

            $keyKnown = $keyId === '' || $keyId === $currentKeyId;
            $sigValid = false;

            if ($signature !== '' && $publicKeyBin !== null) {
                $signatureBin = base64_decode($signature, true);

                if ($signatureBin !== false && strlen($signatureBin) === SODIUM_CRYPTO_SIGN_BYTES) {
                    try {
                        $sigValid = sodium_crypto_sign_verify_detached($signatureBin, $content, $publicKeyBin);
                    } catch (\SodiumException $e) {
                        $sigValid = false;
                    }
                }
            }

            $checksumOk = true;

            if ($checksum !== '') {
                $checksumOk = hash('sha256', $content) === $checksum;
            }

            $score = 0;

            if ($keyKnown) {
                $score++;
            }

            if ($sigValid) {
                $score++;
            }

            if ($checksum === '' || $checksumOk) {
                $score++;
            }

            if ($score === 3) {
                $groups[$groupValue]['trusted']++;
            } elseif ($score >= 1) {
                $groups[$groupValue]['partial']++;
            } else {
                $groups[$groupValue]['untrusted']++;
            }
        }

        $rows = [];

        foreach ($groups as $name => $counts) {
            $rows[] = [$name, $counts['trusted'], $counts['partial'], $counts['untrusted']];
        }

        $this->table(['Group', 'Trusted', 'Partial', 'Untrusted'], $rows);

        return self::SUCCESS;
    }
}
