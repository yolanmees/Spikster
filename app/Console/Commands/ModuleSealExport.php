<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSealExport extends Command
{
    protected $signature = 'module:seal-export {--path= : Directory containing seal sidecars} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export seal metadata as JSON or CSV';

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
                'seal_file' => basename($sealFile),
                'catalog' => $catalogFile,
                'sha256_prefix' => $sha !== '' ? $sha : '',
                'key_id' => $keyId,
                'signed_at' => $signedAt,
            ];
        }

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['seal_file,catalog,sha256_prefix,key_id,signed_at'];

            foreach ($rows as $row) {
                $lines[] = $row['seal_file'].','.$row['catalog'].','.$row['sha256_prefix'].','.$row['key_id'].','.$row['signed_at'];
            }

            $output = implode("\n", $lines)."\n";
        } else {
            $output = json_encode($rows, JSON_PRETTY_PRINT);
        }

        $outPath = (string) $this->option('out');

        if ($outPath !== '') {
            File::put($outPath, (string) $output);

            $this->info('Export written to '.$outPath);
        } else {
            $this->line((string) $output);
        }

        return self::SUCCESS;
    }
}
