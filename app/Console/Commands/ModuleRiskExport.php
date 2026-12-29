<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleRiskExport extends Command
{
    protected $signature = 'module:risk-export {--format=json : Output format (json or csv)} {--group=category : Group field} {--path= : Output file path} {--input= : Input catalog JSON file}';

    protected $description = 'Export risky entries as JSON or CSV';

    public function handle(): int
    {
        $input = (string) $this->option('input');

        if ($input === '') {
            $input = storage_path('app/catalog.json');
        }

        if (! File::exists($input)) {
            $this->error('Catalog file not found: '.$input);

            return self::FAILURE;
        }

        $decoded = json_decode(File::get($input), true);

        if (! is_array($decoded)) {
            $this->error('Invalid catalog file.');

            return self::FAILURE;
        }

        $groupField = (string) $this->option('group');

        if ($groupField === '') {
            $groupField = 'category';
        }

        $currentKeyId = (string) getenv('SPIKSTER_STORE_KEY_ID');
        $now = new \DateTimeImmutable;

        $rows = [];

        foreach ($decoded as $entry) {
            $slug = isset($entry['slug']) ? (string) $entry['slug'] : '(unknown)';
            $groupValue = isset($entry[$groupField]) ? (string) $entry[$groupField] : '(none)';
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

            $rows[] = [
                'slug' => $slug,
                'group' => $groupValue,
                'flags' => $flags,
            ];
        }

        usort($rows, fn ($a, $b) => strcmp($a['slug'], $b['slug']));

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['slug,group,flags'];

            foreach ($rows as $row) {
                $lines[] = $row['slug'].','.$row['group'].',"'.implode(';', $row['flags']).'"';
            }

            $output = implode("\n", $lines)."\n";
        } else {
            $output = json_encode($rows, JSON_PRETTY_PRINT);
        }

        $outPath = (string) $this->option('path');

        if ($outPath !== '') {
            File::put($outPath, (string) $output);

            $this->info('Export written to '.$outPath);
        } else {
            $this->line((string) $output);
        }

        return self::SUCCESS;
    }
}
