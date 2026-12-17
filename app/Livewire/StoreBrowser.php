<?php

namespace App\Livewire;

use App\Services\StoreCatalogService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class StoreBrowser extends Component
{
    public array $packages = [];

    public bool $offline = false;

    public ?int $snapshot = null;

    public string $search = '';

    public string $category = '';

    public function mount(StoreCatalogService $catalog): void
    {
        $result = $catalog->verifiedSnapshot();

        $this->packages = $result['packages'];
        $this->offline = $result['offline'];
        $this->snapshot = $result['snapshot'];
    }

    public function render(): View
    {
        return view('livewire.store-browser');
    }
}
