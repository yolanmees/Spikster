<?php

namespace App\Livewire\Dashboard;

use App\Services\SslCertificateService;
use Livewire\Component;

class CertificateWarnings extends Component
{
    public array $warnings = [];

    public function mount(SslCertificateService $certificates): void
    {
        $this->load($certificates);
    }

    public function load(SslCertificateService $certificates): void
    {
        $this->warnings = $certificates->getExpiringCertificates();
    }

    public function render()
    {
        return view('livewire.dashboard.certificate-warnings');
    }
}
