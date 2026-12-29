<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleVerifyAll extends Command
{
    protected $signature = 'module:verify-all {--limit= : Max entries to verify} {--path= : Path to catalog JSON file}';

    protected $description = 'Batch verify catalog entries';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/catalog.json');
        }

        if (! File::exists($path)) {
            $this->info('No catalog file found: '.$path);

            return self::SUCCESS;
        }

        $decoded = json_decode(File::get($path), true);

        if (! is_array($decoded)) {
            $this->error('Invalid catalog file.');

            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');

        if ($limit < 1) {
            $limit = count($decoded);
        }

        $entries = array_slice($decoded, 0, $limit);

        $publicKey = (string) getenv('SPIKSTER_STORE_PUBLIC_KEY');
        $publicKeyBin = null;

        if ($publicKey !== '') {
            $decodedKey = base64_decode($publicKey, true);

            if ($decodedKey !== false && strlen($decodedKey) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                $publicKeyBin = $decodedKey;
            }
        }

        $valid = 0;
        $invalid = 0;
        $unknown = 0;
        $problems = [];
        $rows = [];

        foreach ($entries as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '(unknown)';
            $signature = isset($entry['signature']) ? (string) $entry['signature'] : '';
            $checksum = isset($entry['checksum']) ? (string) $entry['checksum'] : '';
            $content = isset($entry['content']) ? (string) $entry['content'] : '';

            $status = 'unknown';
            $reason = '';

            if ($signature === '' || $publicKeyBin === null) {
                $status = 'unknown';
                $reason = 'missing signature or public key';
                $unknown++;

                $problems[] = $slug.': '.$reason;
                $rows[] = [$slug, $status, $reason];

                continue;
            }

            $signatureBin = base64_decode($signature, true);

            if ($signatureBin === false || strlen($signatureBin) !== SODIUM_CRYPTO_SIGN_BYTES) {
                $status = 'invalid';
                $reason = 'invalid signature format';
                $invalid++;

                $problems[] = $slug.': '.$reason;
                $rows[] = [$slug, $status, $reason];

                continue;
            }

            if ($checksum !== '' && hash('sha256', $content) !== $checksum) {
                $status = 'invalid';
                $reason = 'checksum mismatch';
                $invalid++;

                $problems[] = $slug.': '.$reason;
                $rows[] = [$slug, $status, $reason];

                continue;
            }

            try {
                $ok = sodium_crypto_sign_verify_detached($signatureBin, $content, $publicKeyBin);
            } catch (\SodiumException $e) {
                $ok = false;
            }

            if ($ok) {
                $status = 'valid';
                $valid++;
            } else {
                $status = 'invalid';
                $reason = 'signature verification failed';
                $invalid++;

                $problems[] = $slug.': '.$reason;
            }

            $rows[] = [$slug, $status, $reason];
        }

        $this->table(['Slug', 'Status', 'Reason'], $rows);
        $this->info('Valid: '.$valid.' | Invalid: '.$invalid.' | Unknown: '.$unknown);

        if (! empty($problems)) {
            $this->warn('Problems:');

            foreach ($problems as $problem) {
                $this->line('  - '.$problem);
            }
        }

        return self::SUCCESS;
    }
}
