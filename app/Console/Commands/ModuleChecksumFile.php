<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleChecksumFile extends Command
{
    protected $signature = 'module:checksum-file {--path= : Path to catalog file} {--algo=sha256 : Hash algorithm (sha256 or md5)}';

    protected $description = 'Compute the checksum of a catalog file';

    public function handle(): int
    {
        $path = (string) $this->option('path');
        $algo = strtolower((string) $this->option('algo'));

        if ($path === '' || ! File::exists($path)) {
            $this->error('File not found.');

            return self::FAILURE;
        }

        if (! in_array($algo, ['sha256', 'md5'], true)) {
            $this->error(sprintf('Unsupported algorithm "%s". Use sha256 or md5.', $algo));

            return self::FAILURE;
        }

        $hash = hash_file($algo, $path);

        if ($hash === false) {
            $this->error('Could not compute hash.');

            return self::FAILURE;
        }

        $this->table(['Algorithm', 'Hash'], [[$algo, $hash]]);

        return self::SUCCESS;
    }
}
