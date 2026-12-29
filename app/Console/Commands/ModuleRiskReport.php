<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleRiskReport extends Command
{
    protected $signature = 'module:risk-report {--group=category : Group field (category, publisher, license)} {--path= : Path to catalog JSON file}';

    protected $description = 'Risk report per group';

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

        $group = (string) $this->option('group');

        if ($group === '') {
            $group = 'category';
        }

        $currentKeyId = (string) getenv('SPIKSTER_STORE_KEY_ID');
        $now = new \DateTimeImmutable;

        $groups = [];

        foreach ($decoded as $entry) {
            $groupValue = isset($entry[$group]) ? (string) $entry[$group] : '(none)';

            if (! isset($groups[$groupValue])) {
                $groups[$groupValue] = [
                    'unsigned' => 0,
                    'unknown_key' => 0,
                    'checksum_issue' => 0,
                    'expired' => 0,
                ];
            }

            $keyId = isset($entry['key_id']) ? (string) $entry['key_id'] : '';
            $signature = isset($entry['signature']) ? (string) $entry['signature'] : '';
            $checksum = isset($entry['checksum']) ? (string) $entry['checksum'] : '';
            $content = isset($entry['content']) ? (string) $entry['content'] : '';
            $signedAt = isset($entry['signed_at']) ? (string) $entry['signed_at'] : '';

            if ($signature === '') {
                $groups[$groupValue]['unsigned']++;
            }

            if ($keyId !== '' && $keyId !== $currentKeyId) {
                $groups[$groupValue]['unknown_key']++;
            }

            if ($checksum !== '' && hash('sha256', $content) !== $checksum) {
                $groups[$groupValue]['checksum_issue']++;
            }

            if ($checksum === '') {
                $groups[$groupValue]['checksum_issue']++;
            }

            if ($signedAt !== '') {
                try {
                    $date = new \DateTimeImmutable($signedAt);
                    $age = $now->diff($date);

                    if ($age->days > 90) {
                        $groups[$groupValue]['expired']++;
                    }
                } catch (\Exception $e) {
                    // ignore parse errors
                }
            }
        }

        $rows = [];

        foreach ($groups as $name => $counts) {
            $rows[] = [
                $name,
                $counts['unsigned'],
                $counts['unknown_key'],
                $counts['checksum_issue'],
                $counts['expired'],
            ];
        }

        $this->table(['Group', 'Unsigned', 'Unknown key', 'Checksum issue', 'Expired'], $rows);

        return self::SUCCESS;
    }
}
