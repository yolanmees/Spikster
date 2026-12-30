<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSnapshot extends Command
{
    protected $signature = 'module:snapshot {--path= : Directory containing seal sidecars} {--out= : Output file path}';

    protected $description = 'Write a deterministic JSON snapshot of seals';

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

        sort($sealFiles);

        $entries = [];

        foreach ($sealFiles as $sealFile) {
            $seal = json_decode(File::get($sealFile), true);

            $sha = '';

            if (is_array($seal) && isset($seal['sha256'])) {
                $sha = (string) $seal['sha256'];
            }

            $keyId = '';

            if (is_array($seal) && isset($seal['key_id'])) {
                $keyId = (string) $seal['key_id'];
            }

            $signedAt = '';

            if (is_array($seal) && isset($seal['signed_at'])) {
                $signedAt = (string) $seal['signed_at'];
            }

            $entries[] = [
                'file' => basename($sealFile),
                'sha256' => $sha,
                'key_id' => $keyId,
                'signed_at' => $signedAt,
            ];
        }

        $output = json_encode($entries, JSON_PRETTY_PRINT);

        $outPath = (string) $this->option('out');

        if ($outPath !== '') {
            File::put($outPath, (string) $output);

            $this->info('Snapshot written to '.$outPath);
        } else {
            $this->line((string) $output);
        }

        return self::SUCCESS;
    }
}
