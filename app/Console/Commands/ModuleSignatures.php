<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSignatures extends Command
{
    protected $signature = 'module:signatures {--path= : Directory containing signature files}';

    protected $description = 'List signature files with key id and signature date';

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

        $rows = [];

        foreach ($sigFiles as $file) {
            $raw = trim(File::get($file));
            $keyId = null;
            $signedAt = null;

            $decoded = json_decode($raw, true);

            if (is_array($decoded)) {
                if (isset($decoded['key_id'])) {
                    $keyId = (string) $decoded['key_id'];
                }

                if (isset($decoded['signed_at'])) {
                    $signedAt = (string) $decoded['signed_at'];
                } elseif (isset($decoded['date'])) {
                    $signedAt = (string) $decoded['date'];
                }
            }

            $rows[] = [
                basename($file),
                $keyId !== null && $keyId !== '' ? $keyId : '(not recorded)',
                $signedAt !== null && $signedAt !== '' ? $signedAt : '(not recorded)',
            ];
        }

        $this->table(
            ['File', 'Key ID', 'Signed at'],
            $rows
        );

        $this->info('Total signature files: '.count($rows));

        return self::SUCCESS;
    }
}
