<?php

namespace App\Livewire\Dashboard;

use App\Services\UnusedCertificateService;
use Livewire\Component;

class UnusedCertificates extends Component
{
    /** @var list<array{domain: string, path: string}> */
    public array $certificates = [];

    public function mount(UnusedCertificateService $certificates): void
    {
        $this->load($certificates);
    }

    public function load(UnusedCertificateService $certificates): void
    {
        $this->certificates = $certificates->find();
    }

    public function render()
    {
        return view('livewire.dashboard.unused-certificates');
    }
}
