<?php

namespace App\Livewire\System;

use App\Models\Module;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\File;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IntegrityHashesPanel extends Component
{
    /** @var array<int, array{module: string, files: array<int, array{file: string, sha256: string}>}> */
    public array $modules = [];

    public string $format = 'json';

    public function mount(): void
    {
        $installed = Module::query()
            ->where('is_installed', true)
            ->orderBy('name')
            ->get();

        foreach ($installed as $module) {
            $path = base_path('Modules/'.str_replace(' ', '', (string) $module->name));

            if (! File::isDirectory($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            $files = [];

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->isReadable()) {
                    $files[] = [
                        'file' => str_replace($path.'/', '', $file->getPathname()),
                        'sha256' => hash_file('sha256', $file->getPathname()),
                    ];
                }
            }

            $this->modules[] = [
                'module' => $module->name,
                'files' => $files,
            ];
        }
    }

    public function export(): StreamedResponse
    {
        $data = $this->modules;

        if ($this->format === 'csv') {
            return response()->streamDownload(function () use ($data): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['module', 'file', 'sha256']);

                foreach ($data as $module) {
                    foreach ($module['files'] as $file) {
                        fputcsv($handle, [$module['module'], $file['file'], $file['sha256']]);
                    }
                }

                fclose($handle);
            }, 'integrity-hashes.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT);
        }, 'integrity-hashes.json', ['Content-Type' => 'application/json']);
    }

    public function render(): View
    {
        return view('livewire.system.integrity-hashes-panel');
    }
}
