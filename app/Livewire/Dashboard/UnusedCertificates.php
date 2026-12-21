<?php

namespace App\Livewire\Dashboard;

use App\Services\UnusedCertificateService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class UnusedCertificates extends Component
{
    /** @var list<array{domain: string, path: string}> */
    public array $certificates = [];

    public function mount(UnusedCertificateService $certificates): void
    {
        try {
            $this->load($certificates);
        } catch (\Throwable $e) {
            $this->certificates = [];
        }
    }

    public function load(UnusedCertificateService $certificates): void
    {
        $result = $certificates->find();
        $this->certificates = (array) $result;
    }

    public function render(): View
    {
        return view('livewire.dashboard.unused-certificates');
    }
}
