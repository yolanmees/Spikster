<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSealRestore extends Command
{
    protected $signature = 'module:seal-restore {--path= : Directory containing catalog and seal files} {--write : Create missing seal sidecars}';

    protected $description = 'Restore missing seal sidecars for catalog files';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/seals');
        }

        if (! File::isDirectory($path)) {
            $this->error('Directory not found: '.$path);

            return self::FAILURE;
        }

        $files = File::files($path);

        $catalogFiles = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.catalog')) {
                $catalogFiles[] = $file->getPathname();
            }
        }

        $write = (bool) $this->option('write');

        $secretKey = (string) getenv('SPIKSTER_STORE_SECRET_KEY');
        $keyId = (string) getenv('SPIKSTER_STORE_KEY_ID');

        $secretKeyBin = null;
        $hasSigning = false;

        if ($secretKey !== '' && $keyId !== '') {
            $decoded = base64_decode($secretKey, true);

            if ($decoded !== false && strlen($decoded) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
                $secretKeyBin = $decoded;
                $hasSigning = true;
            }
        }

        $missing = 0;
        $created = 0;
        $rows = [];

        foreach ($catalogFiles as $catalogFile) {
            $sealFile = $catalogFile.'.seal.json';

            if (File::exists($sealFile)) {
                continue;
            }

            $missing++;

            if ($write) {
                if (! $hasSigning) {
                    $rows[] = [basename($sealFile), 'skipped (no signing config)'];

                    continue;
                }

                $content = (string) File::get($catalogFile);
                $hash = hash('sha256', $content);
                $signature = sodium_crypto_sign_detached($content, $secretKeyBin);
                $sidecar = [
                    'file' => basename($catalogFile),
                    'sha256' => $hash,
                    'key_id' => $keyId,
                    'signature' => base64_encode($signature),
                    'signed_at' => (new \DateTimeImmutable)->format(\DateTimeInterface::ATOM),
                ];

                File::put($sealFile, (string) json_encode($sidecar, JSON_PRETTY_PRINT));
                $created++;
                $rows[] = [basename($sealFile), 'created'];
            } else {
                $rows[] = [basename($sealFile), 'missing'];
            }
        }

        if (empty($rows)) {
            $this->info('All catalog files have seals.');

            return self::SUCCESS;
        }

        $this->table(['Seal', 'Status'], $rows);
        $this->info('Missing: '.$missing.' | Created: '.$created);

        if (! $write) {
            $this->warn('Run with --write to create missing seals.');
        }

        if ($write && ! $hasSigning) {
            $this->warn('Signing config missing; seal creation was skipped.');
        }

        return self::SUCCESS;
    }
}
