<?php

namespace App\Livewire;

use App\Models\ModuleMarketplace;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ModuleStoreAdmin extends Component
{
    public function toggleActive(string $id): void
    {
        $this->toggle($id, 'is_active');
    }

    public function toggleFeatured(string $id): void
    {
        $this->toggle($id, 'is_featured');
    }

    public function toggleVerified(string $id): void
    {
        $this->toggle($id, 'is_verified');
    }

    public function render(): View
    {
        return view('livewire.module-store-admin', [
            'packages' => ModuleMarketplace::query()->orderBy('display_name')->get(),
        ]);
    }

    private function toggle(string $id, string $field): void
    {
        $this->authorize('server.configure');

        $package = ModuleMarketplace::query()->findOrFail($id);
        $package->{$field} = ! $package->{$field};
        $package->save();
    }
}
