<?php

namespace App\Livewire\Dashboard;

use App\Services\SslCertificateService;
use Livewire\Component;

class CertificateWarnings extends Component
{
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

    public function render()
    {
        return view('livewire.dashboard.certificate-warnings');
    }
}
