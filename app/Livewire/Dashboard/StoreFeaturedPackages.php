<?php

namespace App\Livewire\Dashboard;

use App\Services\StoreCatalogService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class StoreFeaturedPackages extends Component
{
    /** @var list<array<string, mixed>> */
    public array $packages = [];

    public bool $offline = false;

    public function mount(StoreCatalogService $catalog): void
    {
        $result = $catalog->verifiedSnapshot();

        $this->offline = $result['offline'];

        $this->packages = array_values(array_filter($result['packages'], function (array $pkg): bool {
            return (bool) ($pkg['featured'] ?? false);
        }));
    }

    public function render(): View
    {
        return view('livewire.dashboard.store-featured-packages', [
            'packages' => $this->packages,
            'offline' => $this->offline,
        ]);
    }
}
