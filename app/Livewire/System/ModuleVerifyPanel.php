<?php

namespace App\Livewire\System;

use App\Models\ModuleMarketplace;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ModuleVerifyPanel extends Component
{
    /** @var array<int, array{package: string, signature: string, checksum: string, status: string}> */
    public array $modules = [];

    public string $format = 'json';

    public function mount(): void
    {
        $packages = ModuleMarketplace::query()
            ->orderBy('package_name')
            ->get();

        foreach ($packages as $package) {
            $compat = $package->compatibility ?? [];

            $signature = $compat['signature'] ?? $compat['signed'] ?? null;
            $checksum = $compat['checksum'] ?? $compat['hash'] ?? $compat['sha256'] ?? null;

            $status = 'unknown';

            if (is_array($signature) && isset($signature['verified']) && $signature['verified'] === true) {
                $status = 'valid';
            } elseif (is_array($signature) && isset($signature['verified']) && $signature['verified'] === false) {
                $status = 'invalid';
            } elseif (is_string($checksum) && trim($checksum) !== '') {
                $status = 'valid';
            }

            $this->modules[] = [
                'package' => $package->package_name ?: $package->slug,
                'signature' => is_array($signature) ? 'present' : (is_string($signature) ? $signature : 'absent'),
                'checksum' => is_string($checksum) && trim($checksum) !== '' ? 'present' : 'absent',
                'status' => $status,
            ];
        }
    }

    public function export(): StreamedResponse
    {
        $data = $this->modules;

        if ($this->format === 'csv') {
            return response()->streamDownload(function () use ($data): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['package', 'signature', 'checksum', 'status']);

                foreach ($data as $row) {
                    fputcsv($handle, [$row['package'], $row['signature'], $row['checksum'], $row['status']]);
                }

                fclose($handle);
            }, 'module-verify.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT);
        }, 'module-verify.json', ['Content-Type' => 'application/json']);
    }

    public function render(): View
    {
        return view('livewire.system.module-verify-panel');
    }
}
