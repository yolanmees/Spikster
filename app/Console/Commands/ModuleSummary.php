<?php

namespace App\Console\Commands;

use App\Models\ModuleMarketplace;
use Illuminate\Console\Command;

class ModuleSummary extends Command
{
    protected $signature = 'module:summary {package : Package name or slug}';

    protected $description = 'Show a compact summary for an app store package';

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

        $rows = [
            ['Package', $entry->package_name ?: $entry->slug],
            ['Version', $entry->version ?? 'unknown'],
            ['License', $compat['license'] ?? 'unknown'],
            ['Rating', isset($compat['rating']) ? (string) $compat['rating'] : 'unknown'],
            ['Downloads', isset($compat['downloads']) ? (string) $compat['downloads'] : 'unknown'],
            ['Size', isset($compat['size']) ? (string) $compat['size'] : 'unknown'],
            ['PHP', $compat['php'] ?? $compat['php_version'] ?? 'unknown'],
            ['Laravel', $compat['laravel'] ?? $compat['laravel_version'] ?? 'unknown'],
        ];

        $this->table(['Field', 'Value'], $rows);

        return self::SUCCESS;
    }
}
