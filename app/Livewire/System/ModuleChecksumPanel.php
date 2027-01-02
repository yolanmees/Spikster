<?php

namespace App\Livewire\System;

use App\Models\ModuleMarketplace;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ModuleChecksumPanel extends Component
{
    /** @var array<int, array{package: string, algorithm: string, checksum: string}> */
    public array $modules = [];

    public string $format = 'json';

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

    public function export(): StreamedResponse
    {
        $data = $this->modules;

        if ($this->format === 'csv') {
            return response()->streamDownload(function () use ($data): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['package', 'algorithm', 'checksum']);

                foreach ($data as $row) {
                    fputcsv($handle, [$row['package'], $row['algorithm'], $row['checksum']]);
                }

                fclose($handle);
            }, 'module-checksums.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT);
        }, 'module-checksums.json', ['Content-Type' => 'application/json']);
    }

    public function render(): View
    {
        return view('livewire.system.module-checksum-panel');
    }
}
