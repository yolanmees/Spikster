<?php

namespace App\Livewire\Dashboard;

use App\Services\StoreCatalogService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class StoreRecentPackages extends Component
{
    /** @var list<array<string, mixed>> */
    public array $packages = [];

    public bool $offline = false;

    public function mount(StoreCatalogService $catalog): void
    {
        $result = $catalog->verifiedSnapshot();

        $this->offline = $result['offline'];

        $packages = $result['packages'];

        // Sort by published_at descending, take 5
        usort($packages, function (array $a, array $b): int {
            return strcmp($b['published_at'] ?? '', $a['published_at'] ?? '');
        });

        $this->packages = array_slice($packages, 0, 5);
    }

    public function render(): View
    {
        return view('livewire.dashboard.store-recent-packages', [
            'packages' => $this->packages,
            'offline' => $this->offline,
        ]);
    }
}
