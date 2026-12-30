<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ModuleScaffoldExport extends Command
{
    protected $signature = 'module:scaffold-export {--path= : Path to manifest JSON file} {--format=json : Output format (json or csv)} {--out= : Output file path}';

    protected $description = 'Export scaffold report results as JSON or CSV';

    public function handle(): int
    {
        $path = (string) $this->option('path');

        if ($path === '' || ! File::exists($path)) {
            $this->error('Manifest file not found: '.$path);

            return self::FAILURE;
        }

        $decoded = json_decode(File::get($path), true);

        if (! is_array($decoded)) {
            $this->error('Invalid JSON file.');

            return self::FAILURE;
        }

        $expected = [
            'package_name',
            'display_name',
            'description',
            'author',
            'version',
            'category',
            'license_type',
            'repository_url',
            'documentation_url',
            'demo_url',
            'compatibility',
        ];

        $present = 0;
        $missing = 0;
        $rows = [];

        foreach ($expected as $field) {
            $isPresent = array_key_exists($field, $decoded);

            if ($isPresent) {
                $present++;
            } else {
                $missing++;
            }

            $rows[] = ['field' => $field, 'status' => $isPresent ? 'present' : 'missing'];
        }

        $slugStatus = 'n/a';

        if (isset($decoded['package_name'])) {
            $slug = (string) $decoded['package_name'];
            $slugStatus = $slug === Str::slug($slug) ? 'valid' : 'invalid';
        }

        $payload = [
            'fields' => $rows,
            'present' => $present,
            'missing' => $missing,
            'slug_status' => $slugStatus,
        ];

        $format = (string) $this->option('format');

        if ($format === '') {
            $format = 'json';
        }

        $output = '';

        if ($format === 'csv') {
            $lines = ['field,status'];

            foreach ($rows as $row) {
                $lines[] = $row['field'].','.$row['status'];
            }

            $lines[] = 'present,'.$present;
            $lines[] = 'missing,'.$missing;
            $lines[] = 'slug_status,'.$slugStatus;

            $output = implode("\n", $lines)."\n";
        } else {
            $output = json_encode($payload, JSON_PRETTY_PRINT);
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
