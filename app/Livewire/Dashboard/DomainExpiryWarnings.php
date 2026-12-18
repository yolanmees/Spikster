<?php

namespace App\Livewire\Dashboard;

use App\Services\DomainService;
use Livewire\Component;

class DomainExpiryWarnings extends Component
{
    public array $warnings = [];

    public function mount(DomainService $domains): void
    {
        try {
            $this->load($domains);
        } catch (\Throwable $e) {
            $this->warnings = [];
        }
    }

    public function load(DomainService $domains): void
    {
        $result = $domains->getExpiringDomains();
        $this->warnings = (array) $result;
    }

    public function render()
    {
        return view('livewire.dashboard.domain-expiry-warnings');
    }
}
