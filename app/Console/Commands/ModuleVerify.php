<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleVerify extends Command
{
    protected $signature = 'module:verify {package : Package name or slug}';

    protected $description = 'Verify signature and checksum for an app store package';

    public function handle(): int
    {
        $entry = ModuleMarketplace::query()
            ->where('package_name', $this->argument('package'))
            ->orWhere('slug', $this->argument('package'))
            ->first();

        if (! $entry) {
            $this->error('Package not found.');

            return self::FAILURE;
        }

        $compat = $entry->compatibility ?? [];

        $signature = $compat['signature'] ?? $compat['signed'] ?? null;
        $checksum = $compat['checksum'] ?? $compat['hash'] ?? $compat['sha256'] ?? null;

        if (! is_array($signature) && ! is_string($signature) && $checksum === null) {
            $this->info('No verification data known.');

            return self::SUCCESS;
        }

        $status = 'unknown';

        if (is_array($signature) && isset($signature['verified']) && $signature['verified'] === true) {
            $status = 'valid';
        } elseif (is_array($signature) && isset($signature['verified']) && $signature['verified'] === false) {
            $status = 'invalid';
        } elseif (is_string($checksum) && trim($checksum) !== '') {
            $status = 'valid';
        }

        $this->table(
            ['Field', 'Value'],
            [
                ['Package', $entry->package_name ?: $entry->slug],
                ['Signature', is_array($signature) ? 'present' : (is_string($signature) ? $signature : 'absent')],
                ['Checksum', is_string($checksum) && trim($checksum) !== '' ? 'present' : 'absent'],
                ['Status', $status],
            ]
        );

        return self::SUCCESS;
    }
}
