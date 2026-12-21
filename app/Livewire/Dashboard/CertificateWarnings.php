<?php

namespace App\Livewire\Dashboard;

use App\Services\SslCertificateService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CertificateWarnings extends Component
{
    /** @var array<int, mixed> */
    public array $warnings = [];

    public function mount(SslCertificateService $certificates): void
    {
        try {
            $this->load($certificates);
        } catch (\Throwable $e) {
            $this->warnings = [];
        }
    }

    public function load(SslCertificateService $certificates): void
    {
        $result = $certificates->getExpiringCertificates();
        $this->warnings = (array) $result;
    }

    public function render(): View
    {
        return view('livewire.dashboard.certificate-warnings');
    }
}
