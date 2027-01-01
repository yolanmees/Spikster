<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleChain extends Command
{
    protected $signature = 'module:chain {--path= : Path to catalog file} {--sig= : Path to detached signature file} {--format=table : Output format (table or json)} {--out= : Write JSON report to file}';

    protected $description = 'Check the full chain for a catalog file';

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

        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');

        // Step 1: file hash
        $hash = hash_file('sha256', $path);
        $hashStatus = $hash !== false ? 'ok' : 'failed';

        // Step 2: checksum sidecar
        $checksumStatus = 'unknown';
        $checksumFile = $path.'.sha256';

        if (File::exists($checksumFile)) {
            $expected = trim(File::get($checksumFile));
            $checksumStatus = hash_equals($expected, (string) $hash) ? 'ok' : 'failed';
        }

        // Step 3: signature
        $signatureStatus = 'unknown';

        if (File::exists($sigPath)) {
            $publicKeyBin = null;

            if ($publicKey !== '') {
                $decoded = base64_decode($publicKey, true);

                if ($decoded !== false && strlen($decoded) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                    $publicKeyBin = $decoded;
                }
            }

            $signature = trim(File::get($sigPath));
            $signatureBin = base64_decode($signature, true);

            if ($publicKeyBin !== null && $signatureBin !== false
                && strlen($signatureBin) === SODIUM_CRYPTO_SIGN_BYTES) {
                $content = File::get($path);

                try {
                    $valid = sodium_crypto_sign_verify_detached($signatureBin, $content, $publicKeyBin);
                    $signatureStatus = $valid ? 'ok' : 'failed';
                } catch (\SodiumException $e) {
                    $signatureStatus = 'failed';
                }
            }
        } else {
            $signatureStatus = 'missing';
        }

        $format = (string) $this->option('format');
        $out = (string) $this->option('out');

        $payload = [
            'file_hash' => $hashStatus,
            'checksum_sidecar' => $checksumStatus,
            'detached_signature' => $signatureStatus,
        ];

        if ($out !== '') {
            if (is_dir($out)) {
                $this->error('Output path is a directory.');

                return self::FAILURE;
            }

            file_put_contents($out, json_encode($payload, JSON_PRETTY_PRINT));

            $this->info("Report written to {$out}");

            if ($hashStatus !== 'ok' || $checksumStatus === 'failed' || $signatureStatus === 'failed') {
                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        if ($format === 'json') {
            $this->line(json_encode($payload));

            if ($hashStatus !== 'ok' || $checksumStatus === 'failed' || $signatureStatus === 'failed') {
                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        $this->table(
            ['Step', 'Status'],
            [
                ['File hash', $hashStatus],
                ['Checksum sidecar', $checksumStatus],
                ['Detached signature', $signatureStatus],
            ]
        );

        if ($hashStatus !== 'ok' || $checksumStatus === 'failed' || $signatureStatus === 'failed') {
            $this->error('Chain check failed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
