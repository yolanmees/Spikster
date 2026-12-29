<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleRiskList extends Command
{
    protected $signature = 'module:risk-list {--group=category : Group field} {--limit= : Max entries} {--path= : Path to catalog JSON file}';

    protected $description = 'List risky entries with flags';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/catalog.json');
        }

        if (! File::exists($path)) {
            $this->error('Catalog file not found: '.$path);

            return self::FAILURE;
        }

        $decoded = json_decode(File::get($path), true);

        if (! is_array($decoded)) {
            $this->error('Invalid catalog file.');

            return self::FAILURE;
        }

        $currentKeyId = (string) getenv('SPIKSTER_STORE_KEY_ID');
        $now = new \DateTimeImmutable;

        $rows = [];

        foreach ($decoded as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '(unknown)';
            $keyId = isset($entry['key_id']) ? (string) $entry['key_id'] : '';
            $signature = isset($entry['signature']) ? (string) $entry['signature'] : '';
            $checksum = isset($entry['checksum']) ? (string) $entry['checksum'] : '';
            $content = isset($entry['content']) ? (string) $entry['content'] : '';
            $signedAt = isset($entry['signed_at']) ? (string) $entry['signed_at'] : '';

            $flags = [];

            if ($signature === '') {
                $flags[] = 'unsigned';
            }

            if ($keyId !== '' && $keyId !== $currentKeyId) {
                $flags[] = 'unknown_key';
            }

            if ($checksum === '') {
                $flags[] = 'missing_checksum';
            } elseif (hash('sha256', $content) !== $checksum) {
                $flags[] = 'checksum_mismatch';
            }

            if ($signedAt !== '') {
                try {
                    $date = new \DateTimeImmutable($signedAt);
                    $age = $now->diff($date);

                    if ($age->days > 90) {
                        $flags[] = 'expired';
                    }
                } catch (\Exception $e) {
                    // ignore
                }
            }

            if (empty($flags)) {
                continue;
            }

            $rows[] = ['slug' => $slug, 'flags' => implode(', ', $flags)];
        }

        usort($rows, fn ($a, $b) => strcmp($a['slug'], $b['slug']));

        $limit = (int) $this->option('limit');

        if ($limit > 0) {
            $rows = array_slice($rows, 0, $limit);
        }

        $out = [];

        foreach ($rows as $row) {
            $out[] = [$row['slug'], $row['flags']];
        }

        $this->table(['Slug', 'Flags'], $out);

        return self::SUCCESS;
    }
}
