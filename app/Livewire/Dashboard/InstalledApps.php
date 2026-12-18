<?php

namespace App\Livewire\Dashboard;

use App\Models\Module;
use App\Services\StoreCatalogService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class InstalledApps extends Component
{
    /** @var list<array<string, mixed>> */
    public array $apps = [];

    public bool $offline = false;

    public function mount(StoreCatalogService $catalog): void
    {
        $result = $catalog->verifiedSnapshot();

        $this->offline = $result['offline'];

        $packagesByKey = [];
        foreach ($result['packages'] as $package) {
            $packagesByKey[$package['key'] ?? ''] = $package;
        }

        $apps = [];
        foreach (Module::where('is_installed', true)->get() as $module) {
            $package = $packagesByKey[$module->alias] ?? null;
            $available = $package['version'] ?? null;

            if ($result['offline']) {
                $source = 'bundled';
            } elseif ($package) {
                $source = 'store';
            } else {
                $source = 'bundled';
            }

            $apps[] = [
                'key' => $module->alias,
                'name' => $module->name,
                'installed_version' => $module->version,
                'source' => $source,
                'available_version' => $available,
                'has_update' => $available && $module->version && version_compare($available, $module->version, '>'),
            ];
        }

        $this->apps = $apps;
    }

    public function render(): View
    {
        return view('livewire.dashboard.installed-apps', [
            'apps' => $this->apps,
            'offline' => $this->offline,
        ]);
    }
}
