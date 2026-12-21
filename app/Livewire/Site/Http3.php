<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\Http3Service;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Http3 extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public bool $quicSupported = true;

    public function mount(DaemonService $daemon): void
    {
        $this->quicSupported = $daemon->nginxSupportsQuic();
    }

    public function toggle(Http3Service $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $enabled = ! (bool) $this->site->http3;
            if ($service->set($this->site, $enabled)) {
                $this->message = $enabled
                    ? 'HTTP/3 is on.'
                    : 'HTTP/3 is off. Browsers use HTTP/1.1 or HTTP/2 for this site.';
            } else {
                $this->message = 'Could not update HTTP/3. Check the daemon and nginx config.';
            }
        } catch (\Throwable $e) {
            $this->message = 'Could not update HTTP/3. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.site.http3');
    }
}
