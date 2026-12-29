<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleKeyExpiry extends Command
{
    protected $signature = 'module:key-expiry {--days=90 : Age threshold in days} {--sig= : Path to signature file or directory}';

    protected $description = 'Report signatures older than the given threshold';

    public function handle(): int
    {
        $days = (int) $this->option('days');

        if ($days < 1) {
            $days = 90;
        }

        $sigPath = (string) $this->option('sig');

        if ($sigPath === '') {
            $this->error('Signature path not provided. Use --sig=.');

            return self::FAILURE;
        }

        $files = [];

        if (File::isDirectory($sigPath)) {
            foreach (File::files($sigPath) as $file) {
                if (str_ends_with($file->getFilename(), '.sig')) {
                    $files[] = $file->getPathname();
                }
            }
        } elseif (File::exists($sigPath)) {
            $files[] = $sigPath;
        } else {
            $this->error('Signature file or directory not found.');

            return self::FAILURE;
        }

        if (empty($files)) {
            $this->info('No signature files found.');

            return self::SUCCESS;
        }

        $now = new \DateTimeImmutable;
        $threshold = $now->modify('-'.$days.' days');
        $rows = [];

        foreach ($files as $file) {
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

            $age = 'unknown';
            $expired = false;

            if ($signedAt !== null && $signedAt !== '') {
                try {
                    $date = new \DateTimeImmutable($signedAt);
                    $diff = $now->diff($date);
                    $age = $diff->days.' days';

                    if ($date < $threshold) {
                        $expired = true;
                    }
                } catch (\Exception $e) {
                    $age = 'unknown';
                }
            }

            $rows[] = [
                $file,
                $keyId !== null && $keyId !== '' ? $keyId : '(not recorded)',
                $signedAt !== null && $signedAt !== '' ? $signedAt : '(not recorded)',
                $age,
                $signedAt === null || $signedAt === '' ? 'unknown age' : ($expired ? 'expired' : 'ok'),
            ];
        }

        $this->table(
            ['File', 'Key ID', 'Signed at', 'Age', 'Status'],
            $rows
        );

        return self::SUCCESS;
    }
}
