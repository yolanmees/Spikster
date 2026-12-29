<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSignaturesCheck extends Command
{
    protected $signature = 'module:signatures-check {--path= : Directory containing signature files}';

    protected $description = 'Batch verify signature files in a directory';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/signatures');
        }

        if (! File::isDirectory($path)) {
            $this->error('Signature directory not found: '.$path);

            return self::FAILURE;
        }

        $files = File::files($path);

        $sigFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.sig')) {
                $sigFiles[] = $file->getPathname();
            }
        }

        if (empty($sigFiles)) {
            $this->info('No signature files found in '.$path);

            return self::SUCCESS;
        }

        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');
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

        foreach ($sigFiles as $sigFile) {
            $base = substr($sigFile, 0, -4);
            $catalogFile = null;

            foreach ([$base, $base.'.json', $base.'.catalog'] as $candidate) {
                if (File::exists($candidate)) {
                    $catalogFile = $candidate;
                    break;
                }
            }

            $raw = trim(File::get($sigFile));
            $signatureB64 = $raw;
            $decodedJson = json_decode($raw, true);

            if (is_array($decodedJson) && isset($decodedJson['signature'])) {
                $signatureB64 = (string) $decodedJson['signature'];
            }

            $signatureBin = base64_decode($signatureB64, true);

            if ($catalogFile === null || $publicKeyBin === null || $signatureBin === false
                || strlen($signatureBin) !== SODIUM_CRYPTO_SIGN_BYTES) {
                $unverifiable++;
                $rows[] = [basename($sigFile), 'unverifiable'];

                continue;
            }

            $content = File::get($catalogFile);

            try {
                $ok = sodium_crypto_sign_verify_detached($signatureBin, $content, $publicKeyBin);
            } catch (\SodiumException $e) {
                $ok = false;
            }

            if ($ok) {
                $valid++;
                $rows[] = [basename($sigFile), 'valid'];
            } else {
                $invalid++;
                $rows[] = [basename($sigFile), 'invalid'];
            }
        }

        $this->table(['File', 'Status'], $rows);
        $this->info('Valid: '.$valid.' | Invalid: '.$invalid.' | Unverifiable: '.$unverifiable);

        return self::SUCCESS;
    }
}
