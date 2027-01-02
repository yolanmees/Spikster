<?php

namespace App\Livewire\System;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\File;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ModuleChainPanel extends Component
{
    /** @var array<int, array{module: string, steps: array<int, array{step: string, status: string}>}> */
    public array $modules = [];

    public string $format = 'json';

    public function mount(): void
    {
        $directory = storage_path('app/module-manifests');

        if (! File::isDirectory($directory)) {
            return;
        }

        $files = File::glob(rtrim($directory, '/').'/*.json');

        foreach ($files as $file) {
            $contents = File::get($file);
            $manifest = json_decode((string) $contents, true);

            if (! is_array($manifest)) {
                $this->modules[] = [
                    'module' => basename($file),
                    'steps' => [
                        ['step' => 'JSON object', 'status' => 'failed'],
                    ],
                ];

                continue;
            }

            $hash = hash_file('sha256', $file);
            $hashStatus = $hash !== false ? 'ok' : 'failed';

            $checksumStatus = 'unknown';
            $checksumFile = $file.'.sha256';

            if (File::exists($checksumFile)) {
                $expected = trim(File::get($checksumFile));
                $checksumStatus = hash_equals($expected, (string) $hash) ? 'ok' : 'failed';
            }

            $this->modules[] = [
                'module' => basename($file),
                'steps' => [
                    ['step' => 'File hash', 'status' => $hashStatus],
                    ['step' => 'Checksum sidecar', 'status' => $checksumStatus],
                ],
            ];
        }
    }

    public function export(): StreamedResponse
    {
        $data = $this->modules;

        if ($this->format === 'csv') {
            return response()->streamDownload(function () use ($data): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['module', 'step', 'status']);

                foreach ($data as $module) {
                    foreach ($module['steps'] as $step) {
                        fputcsv($handle, [$module['module'], $step['step'], $step['status']]);
                    }
                }

                fclose($handle);
            }, 'module-chain.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT);
        }, 'module-chain.json', ['Content-Type' => 'application/json']);
    }

    public function render(): View
    {
        return view('livewire.system.module-chain-panel');
    }
}
