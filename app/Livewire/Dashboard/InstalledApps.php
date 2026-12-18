<?php

namespace App\Livewire\Dashboard;

use App\Models\Module;
use App\Models\ModuleUpdateBackup;
use App\Services\StoreCatalogService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class InstalledApps extends Component
{
    /** @var list<array<string, mixed>> */
    public array $apps = [];

    public bool $offline = false;

    /** @var array<string, mixed>|null */
    public ?array $pendingUninstall = null;

    public ?string $uninstallError = null;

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

            $hasBackup = ModuleUpdateBackup::where('package_key', $module->alias)
                ->where('status', 'success')
                ->exists();

            $apps[] = [
                'key' => $module->alias,
                'name' => $module->name,
                'installed_version' => $module->version,
                'source' => $source,
                'available_version' => $available,
                'has_update' => $available && $module->version && version_compare($available, $module->version, '>'),
                'has_backup' => $hasBackup,
            ];
        }

        $this->apps = $apps;
    }

    public function requestUninstall(string $key): void
    {
        foreach ($this->apps as $app) {
            if (($app['key'] ?? '') === $key) {
                $this->pendingUninstall = $app;
                $this->uninstallError = null;

                return;
            }
        }
    }

    public function cancelUninstall(): void
    {
        $this->pendingUninstall = null;
        $this->uninstallError = null;
    }

    public function confirmUninstall(): void
    {
        if ($this->pendingUninstall === null) {
            return;
        }

        $key = $this->pendingUninstall['key'] ?? '';
        $this->pendingUninstall = null;

        try {
            $module = Module::where('alias', $key)->first();
            if ($module) {
                $module->is_installed = false;
                $module->save();
            }

            $this->apps = array_values(array_filter(
                $this->apps,
                fn ($a) => ($a['key'] ?? '') !== $key
            ));
            $this->uninstallError = null;
        } catch (\Throwable $e) {
            $this->uninstallError = $e->getMessage();
        }
    }

    public function render(): View
    {
        return view('livewire.dashboard.installed-apps', [
            'apps' => $this->apps,
            'offline' => $this->offline,
        ]);
    }
}
