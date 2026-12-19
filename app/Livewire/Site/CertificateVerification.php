<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\CertificateVerificationService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CertificateVerification extends Component
{
    public Site $site;

    /** @var array{checked: bool, hostname_match: bool, chain_valid: bool, valid_to: string|null, errors: list<string>} */
    public array $result = [
        'checked' => false,
        'hostname_match' => false,
        'chain_valid' => false,
        'valid_to' => null,
        'errors' => [],
    ];

    public bool $busy = false;

    public function mount(): void
    {
        $this->check();
    }

    public function check(): void
    {
        $this->busy = true;

        try {
            $this->result = app(CertificateVerificationService::class)->verify($this->site);
        } catch (\Throwable) {
            $this->result = [
                'checked' => false,
                'hostname_match' => false,
                'chain_valid' => false,
                'valid_to' => null,
                'errors' => ['Could not check the certificate. Try again later.'],
            ];
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.certificate-verification');
    }
}
