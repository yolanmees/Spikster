<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\ProxyHeadersService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ProxyHeaders extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public function toggle(ProxyHeadersService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $enabled = ! (bool) $this->site->proxy_headers;
            if ($service->set($this->site, $enabled)) {
                $this->message = $enabled
                    ? 'Proxy headers are on. Apps see the original visitor address and scheme.'
                    : 'Proxy headers are off.';
            } else {
                $this->message = 'Could not update proxy headers. Check the daemon and nginx config.';
            }
        } catch (\Throwable $e) {
            $this->message = 'Could not update proxy headers. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.site.proxy-headers');
    }
}
