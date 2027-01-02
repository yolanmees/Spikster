<?php

namespace App\Livewire\System;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OutdatedModulesPanel extends Component
{
    /** @var array<int, array{module: string, alias: string, installed: string, latest: string, status: string}> */
    public array $modules = [];

    public string $format = 'json';

    public function mount(): void
    {
        $installed = Module::query()
            ->where('is_installed', true)
            ->orderBy('name')
            ->get();

        foreach ($installed as $module) {
            $package = ModuleMarketplace::query()
                ->where('slug', $module->alias)
                ->orWhere('package_name', $module->alias)
                ->first();

            if (! $package || ! $package->version || ! $module->version) {
                $this->modules[] = [
                    'module' => $module->name,
                    'alias' => $module->alias,
                    'installed' => (string) $module->version,
                    'latest' => '-',
                    'status' => 'unknown',
                ];

                continue;
            }

            $status = version_compare($package->version, (string) $module->version, '>') ? 'outdated' : 'up to date';

            $this->modules[] = [
                'module' => $module->name,
                'alias' => $module->alias,
                'installed' => (string) $module->version,
                'latest' => (string) $package->version,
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
                fputcsv($handle, ['module', 'alias', 'installed', 'latest', 'status']);

                foreach ($data as $row) {
                    fputcsv($handle, [$row['module'], $row['alias'], $row['installed'], $row['latest'], $row['status']]);
                }

                fclose($handle);
            }, 'outdated-modules.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT);
        }, 'outdated-modules.json', ['Content-Type' => 'application/json']);
    }

    public function render(): View
    {
        return view('livewire.system.outdated-modules-panel');
    }
}
