<?php

namespace App\Livewire\Dashboard;

use App\Models\Module;
use App\Models\ModuleUpdateBackup;
use App\Services\StoreCatalogService;
use App\Services\StorePackageInstallService;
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

    /** @var array<string, mixed>|null */
    public ?array $pendingRestore = null;

    public ?string $restoreError = null;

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

    public function hasBackupFor(string $key): bool
    {
        return ModuleUpdateBackup::where('package_key', $key)
            ->where('status', 'success')
            ->exists();
    }

    public function requestRestore(string $key): void
    {
        foreach ($this->apps as $app) {
            if (($app['key'] ?? '') === $key && ($app['has_backup'] ?? false)) {
                $backup = ModuleUpdateBackup::where('package_key', $key)
                    ->where('status', 'success')
                    ->latest()
                    ->first();

                $this->pendingRestore = [
                    'key' => $key,
                    'name' => $app['name'] ?? $key,
                    'current_version' => $app['installed_version'] ?? '',
                    'target_version' => $backup->old_version ?? '',
                ];
                $this->restoreError = null;

                return;
            }
        }
    }

    public function cancelRestore(): void
    {
        $this->pendingRestore = null;
        $this->restoreError = null;
    }

    public function confirmRestore(StorePackageInstallService $installer): void
    {
        if ($this->pendingRestore === null) {
            return;
        }

        $pending = $this->pendingRestore;
        $this->pendingRestore = null;

        $key = $pending['key'];
        $targetVersion = $pending['target_version'];
        $currentVersion = $pending['current_version'];

        $result = $installer->fetchDownloadUrl($key, $targetVersion);

        if (! $result['success']) {
            $this->restoreError = $result['error'] ?? 'Download failed';

            return;
        }

        $download = $installer->downloadAndVerify($key, $targetVersion, $result['sha256'] ?? '');

        if (! $download['success']) {
            $this->restoreError = $download['error'] ?? 'Verification failed';

            return;
        }

        // Create backup record for the version being rolled back from
        ModuleUpdateBackup::create([
            'package_key' => $key,
            'old_version' => $currentVersion,
            'new_version' => $targetVersion,
            'status' => 'success',
        ]);

        $module = Module::where('alias', $key)->first();
        if ($module) {
            $module->version = $targetVersion;
            $module->save();
        }

        // Refresh apps list
        $this->mount(app(StoreCatalogService::class));
        $this->restoreError = null;
    }

    public function render(): View
    {
        return view('livewire.dashboard.installed-apps', [
            'apps' => $this->apps,
            'offline' => $this->offline,
        ]);
    }
}
