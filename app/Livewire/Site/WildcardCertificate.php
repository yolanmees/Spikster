<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\WildcardCertificateService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class WildcardCertificate extends Component
{
    public Site $site;

    public string $domain = '';

    public bool $busy = false;

    public ?string $status = null;

    public function mount(): void
    {
        $this->domain = (string) $this->site->domain;
    }

    public function issue(WildcardCertificateService $service): void
    {
        Gate::authorize('manageSsl', $this->site);

        if ($this->busy) {
            return;
        }

        $this->validate([
            'domain' => 'required|string|max:253',
        ]);

        $this->busy = true;
        $this->status = null;

        try {
            if ($service->issue($this->site, $this->domain)) {
                $this->status = 'Wildcard certificate issued for *.'.$this->domain.'.';
            } else {
                $this->status = 'Could not issue the wildcard certificate. Check the daemon and Cloudflare settings.';
            }
        } catch (\Throwable $e) {
            $this->status = 'Could not issue the wildcard certificate. Check the daemon and Cloudflare settings.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.wildcard-certificate');
    }
}
