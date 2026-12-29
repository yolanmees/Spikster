<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleResealAll extends Command
{
    protected $signature = 'module:reseal-all {--path= : Directory containing seal sidecars} {--write : Write fresh seal sidecars}';

    protected $description = 'Batch reseal seal sidecars in a directory';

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

        $write = (bool) $this->option('write');

        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');
        $keyId = (string) getenv('SPIKSTER_STORE_KEY_ID');
        $secretKey = (string) getenv('SPIKSTER_STORE_SECRET_KEY');

        $secretKeyBin = null;

        if ($secretKey !== '') {
            $decoded = base64_decode($secretKey, true);

            if ($decoded !== false && strlen($decoded) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
                $secretKeyBin = $decoded;
            }
        }

        $ok = 0;
        $stale = 0;
        $missing = 0;
        $invalid = 0;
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

            if ($catalogFile === null) {
                $missing++;
                $rows[] = [basename($sealFile), 'missing catalog'];

                continue;
            }

            $content = (string) File::get($catalogFile);
            $hash = hash('sha256', $content);

            $seal = json_decode(File::get($sealFile), true);

            if (! is_array($seal) || ! isset($seal['sha256'])) {
                $invalid++;

                if ($write && $secretKeyBin !== null && $keyId !== '' && $publicKey !== '') {
                    $this->resealFile($catalogFile, $sealFile, $content, $hash, $keyId, $secretKeyBin);
                }

                $rows[] = [basename($sealFile), 'invalid'];

                continue;
            }

            if (! hash_equals((string) $seal['sha256'], $hash)) {
                $stale++;

                if ($write && $secretKeyBin !== null && $keyId !== '' && $publicKey !== '') {
                    $this->resealFile($catalogFile, $sealFile, $content, $hash, $keyId, $secretKeyBin);
                }

                $rows[] = [basename($sealFile), 'stale'];

                continue;
            }

            $ok++;
            $rows[] = [basename($sealFile), 'ok'];
        }

        $this->table(['File', 'Status'], $rows);
        $this->info('OK: '.$ok.' | Stale: '.$stale.' | Invalid: '.$invalid.' | Missing catalog: '.$missing);

        if ($write && ($stale > 0 || $invalid > 0)) {
            $this->info('Reseal complete for stale/invalid sidecars.');
        } elseif (! $write && ($stale > 0 || $invalid > 0)) {
            $this->warn('Run with --write to regenerate stale/invalid sidecars.');
        }

        return self::SUCCESS;
    }

    private function resealFile(string $catalogFile, string $sealFile, string $content, string $hash, string $keyId, string $secretKeyBin): void
    {
        if ($secretKeyBin === '') {
            return;
        }

        $signature = sodium_crypto_sign_detached($content, $secretKeyBin);
        $signedAt = (new \DateTimeImmutable)->format(\DateTimeInterface::ATOM);

        $sidecar = [
            'file' => basename($catalogFile),
            'sha256' => $hash,
            'key_id' => $keyId,
            'signature' => base64_encode($signature),
            'signed_at' => $signedAt,
        ];

        File::put($sealFile, (string) json_encode($sidecar, JSON_PRETTY_PRINT));
    }
}
