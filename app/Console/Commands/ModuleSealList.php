<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSealList extends Command
{
    protected $signature = 'module:seal-list {--path= : Directory containing seal sidecars}';

    protected $description = 'List seal sidecars in a directory';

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

        $rows = [];

        foreach ($sealFiles as $sealFile) {
            $seal = json_decode(File::get($sealFile), true);

            $base = substr($sealFile, 0, -strlen('.seal.json'));
            $catalogFile = basename($base);

            $sha = '';

            if (is_array($seal) && isset($seal['sha256'])) {
                $sha = substr((string) $seal['sha256'], 0, 12);
            }

            $keyId = '';

            if (is_array($seal) && isset($seal['key_id'])) {
                $keyId = (string) $seal['key_id'];
            }

            $signedAt = '';

            if (is_array($seal) && isset($seal['signed_at'])) {
                $signedAt = (string) $seal['signed_at'];
            }

            $rows[] = [
                basename($sealFile),
                $catalogFile,
                $sha !== '' ? $sha : '(unknown)',
                $keyId !== '' ? $keyId : '(unknown)',
                $signedAt !== '' ? $signedAt : '(unknown)',
            ];
        }

        $this->table(
            ['Seal file', 'Catalog', 'SHA256 prefix', 'Key ID', 'Signed at'],
            $rows
        );

        $this->info('Total seal files: '.count($rows));

        return self::SUCCESS;
    }
}
