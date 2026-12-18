<?php

namespace App\Livewire\Dashboard;

use App\Models\Module;
use App\Models\ModuleUpdateBackup;
use App\Services\StoreCatalogService;
use App\Services\StorePackageInstallService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class StoreAvailableUpdates extends Component
{
    /** @var list<array<string, mixed>> */
    public array $updates = [];

    public bool $offline = false;

    /** @var list<array{key:string,status:string,message:string}> */
    public array $results = [];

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

    public function updateAll(StorePackageInstallService $installer): void
    {
        $this->results = [];

        foreach ($this->updates as $update) {
            $key = $update['key'];
            $version = $update['available_version'];
            $oldVersion = $update['current_version'] ?? null;

            $backup = ModuleUpdateBackup::create([
                'package_key' => $key,
                'old_version' => $oldVersion,
                'new_version' => $version,
                'status' => 'pending',
            ]);

            $result = $installer->fetchDownloadUrl($key, $version);

            if (! $result['success']) {
                $backup->update(['status' => 'error', 'error_message' => $result['error'] ?? 'Download failed']);
                $this->results[] = [
                    'key' => $key,
                    'status' => 'error',
                    'message' => $result['error'] ?? 'Download failed',
                ];

                continue;
            }

            $download = $installer->downloadAndVerify($key, $version, $result['sha256'] ?? '');

            if (! $download['success']) {
                $backup->update(['status' => 'error', 'error_message' => $download['error'] ?? 'Verification failed']);
                $this->results[] = [
                    'key' => $key,
                    'status' => 'error',
                    'message' => $download['error'] ?? 'Verification failed',
                ];

                continue;
            }

            $backup->update(['status' => 'success']);
            $this->results[] = [
                'key' => $key,
                'status' => 'success',
                'message' => "Updated {$key} to {$version}.",
            ];
        }

        // Remove successfully updated from list
        $updatedKeys = array_column(
            array_filter($this->results, fn ($r) => $r['status'] === 'success'),
            'key'
        );
        $this->updates = array_values(array_filter(
            $this->updates,
            fn ($u) => ! in_array($u['key'], $updatedKeys, true)
        ));
    }

    public function render(): View
    {
        return view('livewire.dashboard.store-available-updates', [
            'updates' => $this->updates,
            'offline' => $this->offline,
        ]);
    }
}
