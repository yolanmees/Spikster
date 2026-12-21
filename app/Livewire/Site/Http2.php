<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\Http2Service;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Http2 extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public function toggle(Http2Service $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $enabled = ! (bool) $this->site->http2;
            if ($service->set($this->site, $enabled)) {
                $this->message = $enabled
                    ? 'HTTP/2 is on.'
                    : 'HTTP/2 is off. Browsers use HTTP/1.1 for this site.';
            } else {
                $this->message = 'Could not update HTTP/2. Check the daemon and nginx config.';
            }
        } catch (\Throwable $e) {
            $this->message = 'Could not update HTTP/2. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.site.http2');
    }
}
