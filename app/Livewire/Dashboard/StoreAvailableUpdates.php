<?php

namespace App\Livewire\Dashboard;

use App\Models\Module;
use App\Services\StoreCatalogService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class StoreAvailableUpdates extends Component
{
    /** @var list<array<string, mixed>> */
    public array $updates = [];

    public bool $offline = false;

    public function mount(StoreCatalogService $catalog): void
    {
        $result = $catalog->verifiedSnapshot();

        $this->offline = $result['offline'];

        $installed = Module::where('is_installed', true)->get();

        $updates = [];
        foreach ($result['packages'] as $package) {
            $storeVersion = $package['version'] ?? null;
            if (! $storeVersion) {
                continue;
            }

            $module = $installed->firstWhere('alias', $package['key']);
            if (! $module || ! $module->version) {
                continue;
            }

            if (version_compare($storeVersion, $module->version, '>')) {
                $updates[] = [
                    'key' => $package['key'],
                    'display_name' => $package['display_name'] ?? $package['key'],
                    'current_version' => $module->version,
                    'available_version' => $storeVersion,
                ];
            }
        }

        $this->updates = $updates;
    }

    public function render(): View
    {
        return view('livewire.dashboard.store-available-updates', [
            'updates' => $this->updates,
            'offline' => $this->offline,
        ]);
    }
}
