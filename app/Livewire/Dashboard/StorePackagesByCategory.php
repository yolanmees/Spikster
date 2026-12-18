<?php

namespace App\Livewire\Dashboard;

use App\Services\StoreCatalogService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class StorePackagesByCategory extends Component
{
    /** @var array<string, list<array<string, mixed>>> */
    public array $groups = [];

    public bool $offline = false;

    public function mount(StoreCatalogService $catalog): void
    {
        $result = $catalog->verifiedSnapshot();

        $this->offline = $result['offline'];

        $groups = [];
        foreach ($result['packages'] as $package) {
            $category = $package['category'] ?? 'Uncategorized';
            $groups[$category][] = $package;
        }

        ksort($groups);

        $this->groups = $groups;
    }

    public function render(): View
    {
        return view('livewire.dashboard.store-packages-by-category', [
            'groups' => $this->groups,
            'offline' => $this->offline,
        ]);
    }
}
