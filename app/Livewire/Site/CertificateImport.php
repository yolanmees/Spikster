<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\CertificateImportService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CertificateImport extends Component
{
    public Site $site;

    public string $certificate = '';

    public string $chain = '';

    public string $privateKey = '';

    public bool $busy = false;

    public ?string $status = null;

    public function import(CertificateImportService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->validate([
            'certificate' => 'required|string|max:130000',
            'chain' => 'required|string|max:130000',
            'privateKey' => 'required|string|max:130000',
        ]);

        $this->busy = true;
        $this->status = null;

        try {
            if ($service->import($this->site, $this->certificate, $this->chain, $this->privateKey)) {
                $this->status = 'Certificate imported. The old certificate stays active if the install failed.';
                $this->certificate = '';
                $this->chain = '';
                $this->privateKey = '';
            } else {
                $this->status = 'Could not import the certificate. Check the daemon and the PEM data.';
            }
        } catch (\Throwable $e) {
            $this->status = 'Could not import the certificate. Check the daemon and the PEM data.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.certificate-import');
    }
}
