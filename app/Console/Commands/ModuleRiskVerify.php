<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleRiskVerify extends Command
{
    protected $signature = 'module:risk-verify {--group=category : Group field} {--path= : Path to catalog JSON file}';

    protected $description = 'Verify risk state after fixes';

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

        $groupField = (string) $this->option('group');

        if ($groupField === '') {
            $groupField = 'category';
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
            $groupValue = isset($entry[$groupField]) ? (string) $entry[$groupField] : '(none)';

            if (! isset($groups[$groupValue])) {
                $groups[$groupValue] = ['clean' => 0, 'risky' => 0, 'unknown' => 0];
            }

            $keyId = isset($entry['key_id']) ? (string) $entry['key_id'] : '';
            $signature = isset($entry['signature']) ? (string) $entry['signature'] : '';
            $checksum = isset($entry['checksum']) ? (string) $entry['checksum'] : '';
            $content = isset($entry['content']) ? (string) $entry['content'] : '';

            $clean = true;

            if ($signature === '' || $publicKeyBin === null) {
                $groups[$groupValue]['unknown']++;
                $clean = false;

                continue;
            }

            $signatureBin = base64_decode($signature, true);

            if ($signatureBin === false || strlen($signatureBin) !== SODIUM_CRYPTO_SIGN_BYTES) {
                $groups[$groupValue]['risky']++;
                $clean = false;

                continue;
            }

            if ($keyId !== '' && $keyId !== $currentKeyId) {
                $groups[$groupValue]['risky']++;
                $clean = false;

                continue;
            }

            if ($checksum !== '' && hash('sha256', $content) !== $checksum) {
                $groups[$groupValue]['risky']++;
                $clean = false;

                continue;
            }

            try {
                $ok = sodium_crypto_sign_verify_detached($signatureBin, $content, $publicKeyBin);
            } catch (\SodiumException $e) {
                $ok = false;
            }

            if ($ok) {
                $groups[$groupValue]['clean']++;
            } else {
                $groups[$groupValue]['risky']++;
            }
        }

        $rows = [];

        foreach ($groups as $name => $counts) {
            $rows[] = [$name, $counts['clean'], $counts['risky'], $counts['unknown']];
        }

        $this->table(['Group', 'Clean', 'Risky', 'Unknown'], $rows);

        return self::SUCCESS;
    }
}
