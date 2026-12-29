<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleKeyAge extends Command
{
    protected $signature = 'module:key-age {--path= : Path to catalog file} {--sig= : Path to signature file}';

    protected $description = 'Show the age of the signing key used in a signature file';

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

        if (! File::exists($sigPath)) {
            $this->error('Signature file not found.');

            return self::FAILURE;
        }

        $rawSig = trim(File::get($sigPath));
        $keyId = null;
        $signedAt = null;

        $decodedJson = json_decode($rawSig, true);

        if (is_array($decodedJson)) {
            if (isset($decodedJson['key_id'])) {
                $keyId = (string) $decodedJson['key_id'];
            }

            if (isset($decodedJson['signed_at'])) {
                $signedAt = (string) $decodedJson['signed_at'];
            } elseif (isset($decodedJson['date'])) {
                $signedAt = (string) $decodedJson['date'];
            }
        }

        $currentKeyId = (string) getenv('SPIKSTER_STORE_KEY_ID');

        $age = 'unknown';

        if ($signedAt !== null && $signedAt !== '') {
            try {
                $date = new \DateTimeImmutable($signedAt);
                $now = new \DateTimeImmutable;
                $diff = $now->diff($date);
                $age = $diff->format('%a days');
            } catch (\Exception $e) {
                $age = 'unknown';
            }
        }

        $this->table(
            ['Field', 'Value'],
            [
                ['File', $path],
                ['Signature', $sigPath],
                ['Used key id', $keyId !== null && $keyId !== '' ? $keyId : '(not recorded)'],
                ['Current key id', $currentKeyId !== '' ? $currentKeyId : '(not configured)'],
                ['Signed at', $signedAt !== null && $signedAt !== '' ? $signedAt : '(not recorded)'],
                ['Key age', $age],
            ]
        );

        if ($signedAt === null || $signedAt === '') {
            $this->warn('Key age unknown: no signature date recorded in the signature file.');
        }

        return self::SUCCESS;
    }
}
