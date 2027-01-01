<?php

namespace App\Livewire\System;

use App\Models\ModuleMarketplace;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ModuleChecksumPanel extends Component
{
    /** @var array<int, array{package: string, algorithm: string, checksum: string}> */
    public array $modules = [];

    public function mount(): void
    {
        $packages = ModuleMarketplace::query()
            ->orderBy('package_name')
            ->get();

        foreach ($packages as $package) {
            $compat = $package->compatibility ?? [];

            $checksum = $compat['checksum'] ?? $compat['hash'] ?? $compat['sha256'] ?? null;

            $this->modules[] = [
                'package' => $package->package_name ?: $package->slug,
                'algorithm' => isset($compat['checksum']) ? 'checksum' : (isset($compat['hash']) ? 'hash' : (isset($compat['sha256']) ? 'sha256' : '-')),
                'checksum' => is_string($checksum) && trim($checksum) !== '' ? trim($checksum) : '-',
            ];
        }
    }

    public function render(): View
    {
        return view('livewire.system.module-checksum-panel');
    }
}
