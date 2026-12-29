<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSealVerifyAll extends Command
{
    protected $signature = 'module:seal-verify-all {--path= : Directory containing seal sidecars}';

    protected $description = 'Batch verify seal sidecars in a directory';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/seals');
        }

        if (! File::isDirectory($path)) {
            $this->error('Seal directory not found: '.$path);

            return self::FAILURE;
        }

        $files = File::files($path);

        $sealFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.seal.json')) {
                $sealFiles[] = $file->getPathname();
            }
        }

        if (empty($sealFiles)) {
            $this->info('No seal files found in '.$path);

            return self::SUCCESS;
        }

        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');
        $currentKeyId = (string) getenv('SPIKSTER_STORE_KEY_ID');

        $publicKeyBin = null;

        if ($publicKey !== '') {
            $decoded = base64_decode($publicKey, true);

            if ($decoded !== false && strlen($decoded) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                $publicKeyBin = $decoded;
            }
        }

        $valid = 0;
        $invalid = 0;
        $unverifiable = 0;
        $rows = [];

        foreach ($sealFiles as $sealFile) {
            $base = substr($sealFile, 0, -strlen('.seal.json'));
            $catalogFile = null;

            foreach ([$base, $base.'.catalog'] as $candidate) {
                if (File::exists($candidate)) {
                    $catalogFile = $candidate;
                    break;
                }
            }

            if ($catalogFile === null || $publicKeyBin === null) {
                $unverifiable++;
                $rows[] = [basename($sealFile), 'unverifiable'];

                continue;
            }

            $seal = json_decode(File::get($sealFile), true);

            if (! is_array($seal)) {
                $unverifiable++;
                $rows[] = [basename($sealFile), 'unverifiable'];

                continue;
            }

            $content = (string) File::get($catalogFile);
            $hash = hash('sha256', $content);

            $shaOk = isset($seal['sha256']) && hash_equals((string) $seal['sha256'], $hash);
            $keyOk = isset($seal['key_id']) && (string) $seal['key_id'] === $currentKeyId;

            $sigOk = false;

            if (isset($seal['signature'])) {
                $signatureBin = base64_decode((string) $seal['signature'], true);

                if ($signatureBin !== false && strlen($signatureBin) === SODIUM_CRYPTO_SIGN_BYTES) {
                    try {
                        $sigOk = sodium_crypto_sign_verify_detached($signatureBin, $content, $publicKeyBin);
                    } catch (\SodiumException $e) {
                        $sigOk = false;
                    }
                }
            }

            if ($shaOk && $keyOk && $sigOk) {
                $valid++;
                $rows[] = [basename($sealFile), 'valid'];
            } else {
                $invalid++;
                $rows[] = [basename($sealFile), 'invalid'];
            }
        }

        $this->table(['File', 'Status'], $rows);
        $this->info('Valid: '.$valid.' | Invalid: '.$invalid.' | Unverifiable: '.$unverifiable);

        return self::SUCCESS;
    }
}
