<?php

namespace App\Livewire\Dashboard;

use App\Services\DomainService;
use Livewire\Component;

class DomainExpiryWarnings extends Component
{
    public array $warnings = [];

    public function mount(DomainService $domains): void
    {
        $this->load($domains);
    }

    public function load(DomainService $domains): void
    {
        $this->warnings = $domains->getExpiringDomains();
    }

    public function render()
    {
        return view('livewire.dashboard.domain-expiry-warnings');
    }
}
