<?php

namespace App\Livewire\Settings;

use App\Services\PanelDomainRestrictService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PanelDomainRestrict extends Component
{
    public ?string $domain = null;

    public string $message = '';

    public string $error = '';

    public function mount(): void
    {
        $this->domain = app(PanelDomainRestrictService::class)->current();
    }

    public function enable(): void
    {
        $this->error = '';
        $this->message = '';
        $result = app(PanelDomainRestrictService::class)->enable((string) $this->domain);
        if (! ($result['ok'] ?? false)) {
            $this->error = $result['error'] ?? 'Could not enable restriction.';
            // rollback
            app(PanelDomainRestrictService::class)->disable();

            return;
        }
        $this->message = 'Panel locked to this domain.';
    }

    public function disable(): void
    {
        app(PanelDomainRestrictService::class)->disable();
        $this->domain = null;
        $this->message = 'Panel is open again.';
        $this->error = '';
    }

    public function render(): View
    {
        return view('livewire.settings.panel-domain-restrict');
    }
}
